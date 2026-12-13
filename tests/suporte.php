<?php
// Suporte dos testes do kit: dublês das macros do ScriptCase, asserções e
// leitura de arquivos. PHP puro, sem dependências.

// Dublês das macros do ScriptCase, só para o teste. lw_lookup devolve as
// linhas programadas em $GLOBALS['dubles_linhas'] e registra a SQL;
// sc_exec_sql só registra a SQL.
$GLOBALS['dubles_sql'] = array();
$GLOBALS['dubles_linhas'] = array();
function lw_lookup($sql)
{
    $GLOBALS['dubles_sql'][] = $sql;
    return $GLOBALS['dubles_linhas'];
}
function sc_exec_sql($sql)
{
    $GLOBALS['dubles_sql'][] = $sql;
}
function dubles_limpar($linhas = array())
{
    $GLOBALS['dubles_sql'] = array();
    $GLOBALS['dubles_linhas'] = $linhas;
}

class FalhaDeTeste extends Exception
{
}

function confere($condicao, $mensagem)
{
    if (!$condicao) {
        throw new FalhaDeTeste($mensagem);
    }
}

function confere_igual($esperado, $obtido, $mensagem)
{
    if ($esperado !== $obtido) {
        throw new FalhaDeTeste($mensagem . "\n      esperado: " . var_export($esperado, true)
            . "\n      obtido:   " . var_export($obtido, true));
    }
}

function raiz_do_kit()
{
    return dirname(__DIR__);
}

function ler_do_kit($caminho)
{
    $conteudo = file_get_contents(raiz_do_kit() . '/' . $caminho);
    confere($conteudo !== false, 'não foi possível ler ' . $caminho);
    return $conteudo;
}

// Lê uma chave do bloco ```manifesto do MANIFESTO.md.
function manifesto($chave)
{
    $texto = ler_do_kit('MANIFESTO.md');
    confere(preg_match('/```manifesto\s*\n(.*?)\n```/s', $texto, $bloco) === 1, 'MANIFESTO.md sem bloco manifesto');
    foreach (preg_split('/\R/', $bloco[1]) as $linha) {
        $partes = explode(':', $linha, 2);
        if (count($partes) === 2 && trim($partes[0]) === $chave) {
            return trim($partes[1]);
        }
    }
    throw new FalhaDeTeste('MANIFESTO.md sem a chave ' . $chave);
}

// Todos os arquivos do kit, relativos à raiz, fora de .git.
function arquivos_do_kit()
{
    $lista = array();
    $raiz = raiz_do_kit();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $arquivo) {
        $relativo = substr($arquivo->getPathname(), strlen($raiz) + 1);
        if (strpos($relativo, '.git/') === 0) {
            continue;
        }
        $lista[] = str_replace('\\', '/', $relativo);
    }
    sort($lista);
    return $lista;
}

// Executa o PHP atual com argumentos; devolve array(código, saída).
function executar_php($argumentos)
{
    $comando = escapeshellarg(PHP_BINARY);
    foreach ($argumentos as $a) {
        $comando .= ' ' . escapeshellarg($a);
    }
    $saida = array();
    $codigo = 0;
    exec('cd ' . escapeshellarg(raiz_do_kit()) . ' && ' . $comando . ' 2>&1', $saida, $codigo);
    return array($codigo, implode("\n", $saida));
}
