<?php
// =====================================================================
// scriptcase_lint.php — varredura das armadilhas do transpilador
//
// Procura, no FONTE PHP, as formas que o ScriptCase transpila errado.
// Nenhuma delas é erro de PHP: `php -l` passa em todas, e o arquivo só
// quebra depois de gerado — às vezes só em execução, numa aplicação
// específica.
//
// USO
//   php scriptcase_lint.php <arquivo-ou-pasta> [...] [opções]
//
//   --campos=a,b,c        nomes de campo/coluna, separados por vírgula
//   --campos-arquivo=F    um nome por linha (ex.: saída de um SHOW COLUMNS)
//   --prefixos=nfs,pes    infere os nomes dos literais do próprio fonte
//   --macros=sc_exec_sql,sc_lookup
//                         quais macros verificar (padrão: lista interna)
//   --auto-teste          injeta cada armadilha de propósito e confirma
//                         que a regra acusa; não altera arquivo nenhum
//   --quiet               só o resumo
//
// SAÍDA
//   0 = nenhum ERRO. 1 = pelo menos um ERRO. 2 = uso incorreto.
//   AVISO não altera o código de saída.
//
// Sobre --campos e --prefixos: dar os nomes reais é mais preciso. O modo
// por prefixo infere a partir de literais do próprio fonte e pode gerar
// falso positivo — uma variável $conexao sob o prefixo "con", por
// exemplo. Prefira --campos quando tiver o schema à mão.
//
// Este arquivo é PHP comum: roda fora do ScriptCase, em CI ou na mão.
// =====================================================================

// Macros do ScriptCase que o gerador expande para um BLOCO de comandos.
// Nenhuma pode aparecer em expressão nem receber vírgula entre parênteses.
$MACROS_PADRAO = array(
    'sc_exec_sql', 'sc_lookup', 'sc_select', 'sc_select_field',
    'sc_master_value', 'sc_commit_trans', 'sc_rollback_trans',
);

// Funções de introspecção que não se pode usar para decidir fluxo.
$INTROSPECCAO = array(
    'function_exists', 'method_exists', 'get_defined_functions',
    'ReflectionFunction', 'ReflectionMethod', 'ReflectionClass',
);

// ---------------------------------------------------------------------

function lint_uso($msg = '')
{
    if ($msg !== '') { fwrite(STDERR, "erro: $msg\n\n"); }
    fwrite(STDERR, "uso: php scriptcase_lint.php <arquivo-ou-pasta> [...] [opções]\n");
    fwrite(STDERR, "     --campos=a,b,c  --campos-arquivo=F  --prefixos=nfs,pes\n");
    fwrite(STDERR, "     --macros=sc_exec_sql,...  --auto-teste  --quiet\n");
    exit(2);
}

// Separa o fonte em: código sem comentários, variáveis, literais e os
// comentários de uma linha.
//
// Varre TOKENS, não texto. Um comentário que explica a armadilha contém
// exemplos das formas proibidas; grep os acusaria como se fossem código.
function lint_tokenizar($fonte)
{
    $r = array('codigo' => '', 'variaveis' => array(), 'literais' => array(),
               'comentarios_linha' => array(), 'linha_de' => array());
    foreach (token_get_all($fonte) as $t) {
        if (!is_array($t)) { $r['codigo'] .= $t; continue; }
        if ($t[0] === T_COMMENT) {
            // // e # são de uma linha; /* */ não encerra o modo PHP.
            if (substr($t[1], 0, 2) === '//' || substr($t[1], 0, 1) === '#') {
                $r['comentarios_linha'][] = array($t[2], $t[1]);
            }
            continue;
        }
        if ($t[0] === T_DOC_COMMENT) { continue; }
        $r['codigo'] .= $t[1];
        if ($t[0] === T_VARIABLE) {
            $nome = strtolower(ltrim($t[1], '$'));
            if (!isset($r['variaveis'][$nome])) { $r['variaveis'][$nome] = $t[2]; }
        } elseif ($t[0] === T_CONSTANT_ENCAPSED_STRING || $t[0] === T_ENCAPSED_AND_WHITESPACE) {
            $r['literais'][] = $t[1];
        }
    }
    return $r;
}

// Linha aproximada de uma posição no código sem comentários. Serve para
// orientar, não para apontar com exatidão: o código foi recomposto.
function lint_linha_aprox($codigo, $pos)
{
    return substr_count(substr($codigo, 0, $pos), "\n") + 1;
}

// ---------------------------------------------------------------------
// As regras. Cada uma devolve uma lista de achados.
// ---------------------------------------------------------------------

// Regra 1 — macro dentro de expressão.
// A macro vira um BLOCO de comandos; em ternário, atribuição ou
// concatenação os comandos entram no meio da expressão.
//   $r = ($c === null) ? sc_exec_sql($sql) : ...
//   -> Parse error: Unclosed '{' ... does not match ')'
function lint_macro_em_expressao($tk, $macros)
{
    $achados = array();
    foreach ($macros as $m) {
        $padrao = '/(\?|=|\.|\breturn\b|\(\s*)\s*' . preg_quote($m, '/') . '\s*\(/';
        if (preg_match_all($padrao, $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[0] as $o) {
                $achados[] = array('ERRO', lint_linha_aprox($tk['codigo'], $o[1]),
                    "$m() dentro de expressão",
                    'a macro expande para um bloco de comandos; use comando próprio');
            }
        }
    }
    return $achados;
}

// Regra 2 — forma do argumento da macro.
// O parser separa argumentos por vírgula sem entender aspas nem
// parênteses. Vírgula dentro de string vira separador falso. E o nome da
// conexão, 2º argumento, precisa ser literal.
function lint_macro_argumento($tk, $macros)
{
    $achados = array();
    foreach ($macros as $m) {
        $padrao = '/\b' . preg_quote($m, '/') . '\s*\(([^;\n]*)\)\s*;/';
        if (!preg_match_all($padrao, $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) { continue; }
        foreach ($mm[1] as $i => $o) {
            $arg = trim($o[0]);
            $linha = lint_linha_aprox($tk['codigo'], $mm[0][$i][1]);
            if ($arg === '') { continue; }
            $partes = explode(',', $arg);
            // Concatenação ou literal no 1º argumento.
            if (preg_match('/[.\'"]/', $partes[0])) {
                $achados[] = array('ERRO', $linha, "$m() com expressão no argumento",
                    'monte a SQL numa variável antes e passe só a variável');
            }
            // 2º argumento: só literal entre aspas é aceito pelo gerador.
            if (count($partes) > 1) {
                $conexao = trim($partes[1]);
                if ($conexao !== '' && $conexao[0] !== "'" && $conexao[0] !== '"') {
                    $achados[] = array('ERRO', $linha, "$m() com conexão em variável",
                        'o 2º argumento precisa ser literal; com variável gera '
                        . '"$nm_select = $sql, $conexao;"');
                }
            }
            // Mais de 2 argumentos quase sempre é vírgula de string contada errado.
            if (count($partes) > 2) {
                $achados[] = array('AVISO', $linha, "$m() com mais de 2 argumentos aparentes",
                    'pode ser vírgula dentro de string sendo lida como separador');
            }
        }
    }
    return $achados;
}

// Regra 3 — retorno da macro aproveitado.
// A expansão termina em $rf->Close(), sem return. $r = sc_exec_sql($sql)
// recebe a SQL, porque a expansão começa com $nm_select = $sql: é truthy
// e passa despercebido.
function lint_macro_retorno($tk, $macros)
{
    $achados = array();
    foreach ($macros as $m) {
        $padrao = '/\$\w+\s*=\s*' . preg_quote($m, '/') . '\s*\(/';
        if (preg_match_all($padrao, $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[0] as $o) {
                $achados[] = array('ERRO', lint_linha_aprox($tk['codigo'], $o[1]),
                    "retorno de $m() atribuído",
                    'a macro não devolve valor; a variável recebe a própria SQL');
            }
        }
    }
    return $achados;
}

// Regra 4 — variável com nome de campo.
// O ScriptCase reescreve toda variável homônima de um campo da aplicação
// para $this->campo, e reescreve PELA METADE: sobra "Undefined variable"
// só em execução, só na aplicação cujo campo colide.
function lint_variavel_campo($tk, $campos, $prefixos)
{
    $nomes = array();
    foreach ($campos as $c) { $nomes[strtolower(trim($c))] = true; }

    // Sem lista explícita, infere dos literais: nomes de coluna aparecem
    // em SQL e em mapas de campo.
    if ($prefixos) {
        $alt = implode('|', array_map(function ($p) { return preg_quote(trim($p), '/'); }, $prefixos));
        foreach ($tk['literais'] as $lit) {
            if (preg_match_all('/\b((?:' . $alt . ')[a-z0-9_]{2,})\b/i', $lit, $mc)) {
                foreach ($mc[1] as $c) { $nomes[strtolower($c)] = true; }
            }
        }
    }

    $achados = array();
    foreach ($tk['variaveis'] as $v => $linha) {
        if (isset($nomes[$v])) {
            $achados[] = array('ERRO', $linha, "variável \$$v tem nome de campo",
                'o ScriptCase a reescreve para $this->' . $v . ' pela metade; use outro nome');
        }
    }
    return $achados;
}

// Regra 5 — tag de fechamento dentro de comentário de uma linha.
// Encerra o modo PHP: o resto do arquivo sai como texto. É do PHP, não do
// ScriptCase. Só /* */ protege.
function lint_tag_em_comentario($fonte)
{
    // NAO procure a tag dentro do texto do comentário: o lexer já a
    // tirou de lá. Ao encontrá-la num comentário de uma linha ele FECHA o
    // comentário e emite T_CLOSE_TAG — que é justamente o sintoma.
    //
    // Então o que se procura é um T_CLOSE_TAG logo depois de um comentário
    // de uma linha. A tag legítima no fim do arquivo vem depois de ';' ou
    // de espaço, nunca de comentário.
    $achados = array();
    $ts = token_get_all($fonte);
    for ($i = 1; $i < count($ts); $i++) {
        $t = $ts[$i];
        $ehFecha = (is_array($t) && $t[0] === T_CLOSE_TAG);
        if (!$ehFecha) { continue; }
        $ant = $ts[$i - 1];
        if (is_array($ant) && $ant[0] === T_COMMENT
            && (substr($ant[1], 0, 2) === '//' || substr($ant[1], 0, 1) === '#')) {
            $achados[] = array('ERRO', $ant[2], 'tag de fechamento dentro de comentário //',
                'encerra o modo PHP; o resto do arquivo sai como texto');
        }
    }
    return $achados;
}

// Regra 6 — introspecção decidindo fluxo.
// Em biblioteca interna: ReflectionFunction dá tela branca,
// get_defined_functions() vem vazio, function_exists() devolve false para
// função que acabou de executar.
function lint_introspeccao($tk, $lista)
{
    // function_exists('mb_strtolower') é LEGÍTIMO: testa uma extensão do
    // PHP, não uma função do projeto. O que não funciona no ScriptCase é
    // testar função da própria biblioteca. Então só avisa quando o nome
    // consultado NÃO é nativo — é aí que a resposta mente.
    $nativas = array();
    $d = get_defined_functions();
    foreach ($d['internal'] as $f) { $nativas[strtolower($f)] = true; }
    // Existem conforme o SAPI: ausentes no CLI, presentes sob Apache.
    // Testá-las com function_exists() é correto e não deve gerar aviso.
    foreach (array('getallheaders', 'apache_request_headers', 'apache_response_headers',
                   'apache_getenv', 'apache_setenv', 'fastcgi_finish_request',
                   'litespeed_request_headers') as $f) {
        $nativas[$f] = true;
    }

    $achados = array();
    foreach ($lista as $f) {
        if ($f[0] === 'R') {
            $padrao = '/\bnew\s+' . preg_quote($f, '/') . '\s*\(/';
            if (preg_match_all($padrao, $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[0] as $o) {
                    $achados[] = array('AVISO', lint_linha_aprox($tk['codigo'], $o[1]),
                        "$f não é confiável em biblioteca interna",
                        'dá tela branca; não use introspecção para decidir fluxo');
                }
            }
            continue;
        }
        // Captura o nome consultado, quando for literal.
        $padrao = '/\b' . preg_quote($f, '/') . '\s*\(\s*([\'"])([A-Za-z_][A-Za-z0-9_]*)\1/';
        if (preg_match_all($padrao, $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[2] as $o) {
                if (isset($nativas[strtolower($o[0])])) { continue; }   // extensão: tudo bem
                $achados[] = array('AVISO', lint_linha_aprox($tk['codigo'], $o[1]),
                    "$f('" . $o[0] . "') sobre função do projeto",
                    'em biblioteca interna a resposta não é confiável');
            }
        }
        // Nome em variável: não dá para saber, avisa.
        $padrao = '/\b' . preg_quote($f, '/') . '\s*\(\s*\$/';
        if (preg_match_all($padrao, $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[0] as $o) {
                $achados[] = array('AVISO', lint_linha_aprox($tk['codigo'], $o[1]),
                    "$f() com nome em variável",
                    'se for função do projeto, a resposta não é confiável');
            }
        }
    }
    return $achados;
}

// Regra 7 — CURLOPT_* como chave de array.
// Em PHP puro funciona (CURLOPT_URL = 10002); no ScriptCase, não. Use
// curl_setopt() individual, com a constante como ARGUMENTO.
function lint_curlopt_array($tk)
{
    $achados = array();
    if (preg_match_all('/CURLOPT_\w+\s*=>/', $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
        foreach ($mm[0] as $o) {
            $achados[] = array('ERRO', lint_linha_aprox($tk['codigo'], $o[1]),
                'CURLOPT_* usada como chave de array',
                'use curl_setopt($ch, CURLOPT_X, $v), uma chamada por opção');
        }
    }
    return $achados;
}

// Regra 8 — preg_replace sem guarda de nulo.
// Devolve null quando o padrão não compila (\p{C} sem UCP, por exemplo) e
// null vira string vazia sem aviso: o campo chega vazio na API.
function lint_preg_sem_guarda($tk)
{
    $achados = array();
    // Um aviso por arquivo, não por chamada: um arquivo que trata regex
    // tem dezenas, e o ruído esconde os ERROs. E se o arquivo já define um
    // wrapper que trata o null, nem avisa.
    $temWrapper = preg_match('/preg_replace\s*\([^;]*\)\s*;\s*return\s*\(?\s*\$\w+\s*===\s*null/s',
        $tk['codigo']) === 1;
    if (!$temWrapper
        && preg_match_all('/\bpreg_replace\s*\(/', $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
        $achados[] = array('AVISO', lint_linha_aprox($tk['codigo'], $mm[0][0][1]),
            count($mm[0]) . ' chamada(s) a preg_replace() sem wrapper',
            'devolve null em erro de padrão, e null vira string vazia sem aviso');
    }
    if (preg_match_all('/\\\\[pP]\{\w+\}/', $tk['codigo'], $mm, PREG_OFFSET_CAPTURE)) {
        foreach ($mm[0] as $o) {
            $achados[] = array('ERRO', lint_linha_aprox($tk['codigo'], $o[1]),
                'propriedade Unicode \\p{...} no padrão',
                'exige PCRE com UCP; sem ele o padrão não compila. Use faixas \\x{...}');
        }
    }
    return $achados;
}

// ---------------------------------------------------------------------

function lint_arquivo($caminho, $opts)
{
    $fonte = file_get_contents($caminho);
    if ($fonte === false) { return array(array('ERRO', 0, 'não foi possível ler', $caminho)); }
    $tk = lint_tokenizar($fonte);
    return array_merge(
        lint_macro_em_expressao($tk, $opts['macros']),
        lint_macro_argumento($tk, $opts['macros']),
        lint_macro_retorno($tk, $opts['macros']),
        lint_variavel_campo($tk, $opts['campos'], $opts['prefixos']),
        lint_tag_em_comentario($fonte),
        lint_introspeccao($tk, $opts['introspeccao']),
        lint_curlopt_array($tk),
        lint_preg_sem_guarda($tk)
    );
}

function lint_arquivos_de($alvo)
{
    if (is_file($alvo)) { return array($alvo); }
    if (!is_dir($alvo)) { return array(); }
    $out = array();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($alvo));
    foreach ($it as $f) {
        if ($f->isFile() && strtolower($f->getExtension()) === 'php') { $out[] = $f->getPathname(); }
    }
    sort($out);
    return $out;
}

// ---------------------------------------------------------------------
// Auto-teste: injeta cada armadilha num fonte de mentira e confirma que a
// regra acusa. Nenhum arquivo do projeto é tocado.
//
// Existe porque, construindo estas regras, duas passaram por engano: uma
// casava prefixo em vez de nome de coluna, outra lia o fonte como texto e
// acusava os próprios comentários. Regra que nunca falhou não foi testada.
// ---------------------------------------------------------------------

function lint_auto_teste($opts)
{
    $casos = array(
        'macro em ternário' => array(
            'fonte' => '<?php function f($s,$c){ $r = ($c===null) ? sc_exec_sql($s) : 1; }',
            'espera' => 'dentro de expressão'),
        'macro com concatenação' => array(
            'fonte' => '<?php function f($x,$i){ sc_exec_sql("UPDATE t SET a=\'" . $x . "\'"); }',
            'espera' => 'expressão no argumento'),
        'macro com vírgula em string' => array(
            'fonte' => '<?php function f($i){ sc_exec_sql("UPDATE t SET a=\'erro, grave\'"); }',
            'espera' => 'expressão no argumento'),
        'conexão em variável' => array(
            'fonte' => '<?php function f($s,$c){ sc_exec_sql($s, $c); }',
            'espera' => 'conexão em variável'),
        'retorno da macro atribuído' => array(
            'fonte' => '<?php function f($s){ $r = sc_exec_sql($s); return $r; }',
            'espera' => 'atribuído'),
        'variável com nome de campo' => array(
            'fonte' => '<?php function f($nfsid){ $q = "SELECT nfsid FROM notafiscal"; return $nfsid; }',
            'espera' => 'nome de campo',
            // A regra precisa saber quais são os campos; o auto-teste não
            // pode depender de o operador ter passado --prefixos.
            'opts' => array('prefixos' => array('nfs'))),
        'tag em comentário //' => array(
            'fonte' => "<?php\n// comentario com ?" . "> no meio\n\$x=1;",
            'espera' => 'dentro de comentário'),
        'CURLOPT como chave' => array(
            'fonte' => '<?php $o = array(CURLOPT_URL => "x");',
            'espera' => 'chave de array'),
        'propriedade Unicode' => array(
            'fonte' => '<?php $x = preg_replace("/\\p{C}/u", "", $t);',
            'espera' => 'Unicode'),
        'introspecção' => array(
            'fonte' => '<?php if (function_exists("x")) { echo 1; }',
            'espera' => 'sobre função do projeto'),
    );

    echo "AUTO-TESTE — cada regra tem de acusar a armadilha injetada\n\n";
    $tmp = tempnam(sys_get_temp_dir(), 'sclint') . '.php';
    $ok = 0; $falhas = 0;

    foreach ($casos as $rotulo => $caso) {
        file_put_contents($tmp, $caso['fonte']);
        $o = isset($caso['opts']) ? array_merge($opts, $caso['opts']) : $opts;
        $achados = lint_arquivo($tmp, $o);
        $pegou = false;
        foreach ($achados as $a) {
            if (strpos($a[2], $caso['espera']) !== false) { $pegou = true; break; }
        }
        if ($pegou) { $ok++; printf("  ok    %s\n", $rotulo); }
        else { $falhas++; printf("  FALHA %s  <- a regra não acusou\n", $rotulo); }
    }

    // Controle negativo: código correto não pode gerar ERRO.
    file_put_contents($tmp, '<?php' . "\n"
        . 'function lwnfse_db_executar($sql)' . "\n"
        . '{' . "\n"
        . '    sc_exec_sql($sql);' . "\n"
        . '    return true;' . "\n"
        . '}' . "\n"
        . 'function g($lwnfsid)' . "\n"
        . '{' . "\n"
        . '    $sql = "UPDATE notafiscal SET nfsstatus = \'ok\' WHERE nfsid = " . (int) $lwnfsid;' . "\n"
        . '    sc_exec_sql($sql);' . "\n"
        . '}' . "\n");
    $erros = 0;
    foreach (lint_arquivo($tmp, $opts) as $a) { if ($a[0] === 'ERRO') { $erros++; echo "    -> $a[2]\n"; } }
    if ($erros === 0) { $ok++; echo "  ok    código correto não gera ERRO (controle negativo)\n"; }
    else { $falhas++; echo "  FALHA código correto gerou $erros ERRO(s)\n"; }

    @unlink($tmp);
    printf("\n%s\nOK: %d | FALHAS: %d\n", str_repeat('=', 58), $ok, $falhas);
    return $falhas === 0 ? 0 : 1;
}

// ---------------------------------------------------------------------
// Entrada
// ---------------------------------------------------------------------

$alvos = array();
$opts = array('campos' => array(), 'prefixos' => array(),
              'macros' => $MACROS_PADRAO, 'introspeccao' => $INTROSPECCAO,
              'quiet' => false, 'auto' => false);

for ($i = 1; $i < $argc; $i++) {
    $a = $argv[$i];
    if (strpos($a, '--campos=') === 0) {
        $opts['campos'] = array_filter(explode(',', substr($a, 9)));
    } elseif (strpos($a, '--campos-arquivo=') === 0) {
        $f = substr($a, 17);
        if (!is_file($f)) { lint_uso("arquivo de campos não encontrado: $f"); }
        $opts['campos'] = array_filter(array_map('trim', file($f)));
    } elseif (strpos($a, '--prefixos=') === 0) {
        $opts['prefixos'] = array_filter(explode(',', substr($a, 11)));
    } elseif (strpos($a, '--macros=') === 0) {
        $opts['macros'] = array_filter(explode(',', substr($a, 9)));
    } elseif ($a === '--auto-teste') { $opts['auto'] = true;
    } elseif ($a === '--quiet') { $opts['quiet'] = true;
    } elseif (strpos($a, '--') === 0) { lint_uso("opção desconhecida: $a");
    } else { $alvos[] = $a; }
}

if ($opts['auto']) { exit(lint_auto_teste($opts)); }
if (!$alvos) { lint_uso('informe ao menos um arquivo ou pasta'); }
if (!$opts['campos'] && !$opts['prefixos']) {
    fwrite(STDERR, "aviso: sem --campos nem --prefixos, a regra de variável "
        . "homônima de campo não roda.\n\n");
}

$erros = 0; $avisos = 0; $arquivos = 0;
foreach ($alvos as $alvo) {
    foreach (lint_arquivos_de($alvo) as $arq) {
        $arquivos++;
        $achados = lint_arquivo($arq, $opts);
        if (!$achados) { continue; }
        usort($achados, function ($a, $b) { return $a[1] - $b[1]; });
        if (!$opts['quiet']) { echo "\n$arq\n"; }
        foreach ($achados as $a) {
            if ($a[0] === 'ERRO') { $erros++; } else { $avisos++; }
            if (!$opts['quiet']) {
                printf("  %-5s linha ~%-5d %s\n          %s\n", $a[0], $a[1], $a[2], $a[3]);
            }
        }
    }
}

printf("\n%s\n%d arquivo(s) | %d ERRO(s) | %d aviso(s)\n",
    str_repeat('=', 58), $arquivos, $erros, $avisos);
exit($erros > 0 ? 1 : 0);
