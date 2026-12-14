<?php
// T10 — Conteúdo público: todo arquivo do repositório é varrido.
//
// Nomes de sistema anterior e de clientes não podem aparecer no
// repositório público nem dentro deste teste. Por isso ficam aqui só como
// SHA-256 do termo normalizado (minúsculas, sem acento, palavras separadas
// por um espaço); o texto é quebrado em palavras e cada sequência de 1 a 3
// palavras é comparada pelo hash.

function publico_termos_recusados()
{
    return array(
        'e6e267ea7f467eded16da48146aaf82ad664a948e7a157c4e87f020e85d11729',
        '6c26621d6aa6cb080784849442661607999215a699b0c5ab8a2ce5ff91c309c6',
        'ae32cfa161011d7333fc35fbb7ced3ec39c74a1cec5b56fe95693f9f7472559e',
        '8e7a6c3649af82ab241eb1b64d818331435fa599497b5a96706f5617cabb673d',
        '48803cad0f3dcf6436b26680f2c253e8e17da7005ab6ec25edff725183fc5d75',
        'f2ed192c7e3a1c0233c5c2b628c55fd5aefe375bba738f6a64fef1e649384992',
        '4417cb33319101f3e6f15a4ab984cba1d19cb14993ee12b9995df7245a4dae98',
        '2aa7f674d8c329b36d59c3798b8d4a43f716bd6d7f3221c3866ae4c956fb490f',
        'd7c689f73966f5d0bc3d7559588fff032f4fed3432c5f50c0819fd6ba610f3fa',
        '8fead3c1a39a72e7f54033be6617e5b85f689839ddd5e0a0adaaaaec2b4bb73f',
        '84b52cc83424c203e6fa34d20fa602e880be803ab9351d0bf0b4343cb943afd4',
        'ff8651788481fabdfc19118a56eaa32f54185b30413566473863167a090032d7',
    );
}

// Termos que também são palavra comum em minúsculas: recusados só na grafia
// de nome próprio (inicial maiúscula ou tudo em maiúsculas). Mesmo SHA-256,
// mas da palavra sem acento e COM as maiúsculas preservadas.
function publico_termos_recusados_com_maiuscula()
{
    return array(
        '794b62510ba9e570cc6db0f7eef48f9dc29181b7296ca0a6afacda3e3cf8f644',
        '70ff34c85eb7465fc3827860109f8df6dc4541cee9f6abd61e58f486f310a9c0',
    );
}

// Documentos fictícios de exemplo aceitos (sem titular).
function publico_documentos_ficticios()
{
    return array('11222333000181', '12345678909');
}

// Domínios aceitos em URL.
function publico_dominios_aceitos()
{
    return array('lideraweb.com', 'lideraweb.com.br', 'example.com', 'example', 'github.com');
}

function publico_palavras($texto)
{
    return preg_split('/[^a-z0-9]+/', strtolower(publico_sem_acento($texto)), -1, PREG_SPLIT_NO_EMPTY);
}

// Palavras sem acento, com as maiúsculas preservadas.
function publico_palavras_com_maiuscula($texto)
{
    return preg_split('/[^A-Za-z0-9]+/', publico_sem_acento($texto), -1, PREG_SPLIT_NO_EMPTY);
}

function publico_sem_acento($texto)
{
    return strtr($texto, array(
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I',
        'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ç' => 'C'));
}

function publico_dv_valido($doc)
{
    if (strlen($doc) === 11) {
        if (preg_match('/^(\d)\1{10}$/', $doc) === 1) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $doc[$i] * ($t + 1 - $i);
            }
            if ((int) $doc[$t] !== ((10 * $soma) % 11) % 10) {
                return false;
            }
        }
        return true;
    }
    if (strlen($doc) === 14) {
        if (preg_match('/^(\d)\1{13}$/', $doc) === 1) {
            return false;
        }
        foreach (array(12, 13) as $t) {
            $pesos = ($t === 12) ? array(5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2) : array(6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $doc[$i] * $pesos[$i];
            }
            $dv = $soma % 11 < 2 ? 0 : 11 - $soma % 11;
            if ((int) $doc[$t] !== $dv) {
                return false;
            }
        }
        return true;
    }
    return false;
}

function publico_arquivos_de_texto()
{
    $textos = array();
    foreach (arquivos_do_kit() as $arquivo) {
        if (in_array($arquivo, array('colunas.txt', 'openapi.json', 'titulos.txt'), true)) {
            continue; // gerados localmente e ignorados pelo .gitignore
        }
        $textos[$arquivo] = ler_do_kit($arquivo);
    }
    return $textos;
}

function teste_publico_sem_termos_recusados()
{
    $recusados = array_flip(publico_termos_recusados());
    foreach (publico_arquivos_de_texto() as $arquivo => $texto) {
        $palavras = publico_palavras($texto);
        $n = count($palavras);
        for ($i = 0; $i < $n; $i++) {
            $sequencia = '';
            for ($k = 0; $k < 3 && $i + $k < $n; $k++) {
                $sequencia .= ($k === 0 ? '' : ' ') . $palavras[$i + $k];
                if (isset($recusados[hash('sha256', $sequencia)])) {
                    throw new FalhaDeTeste("$arquivo: termo recusado (sistema anterior ou cliente) perto de \"" . $palavras[$i] . '"');
                }
            }
        }
    }
}

function teste_publico_sem_termos_recusados_com_maiuscula()
{
    $recusados = array_flip(publico_termos_recusados_com_maiuscula());
    foreach (publico_arquivos_de_texto() as $arquivo => $texto) {
        foreach (publico_palavras_com_maiuscula($texto) as $palavra) {
            if (isset($recusados[hash('sha256', $palavra)])) {
                throw new FalhaDeTeste("$arquivo: termo recusado (cliente) com grafia de nome próprio");
            }
        }
    }
}

function teste_publico_sem_cpf_cnpj_real()
{
    $ficticios = publico_documentos_ficticios();
    foreach (publico_arquivos_de_texto() as $arquivo => $texto) {
        $padrao = '/(?<![\dA-Za-z])(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{11}|\d{14})(?![\dA-Za-z])/';
        preg_match_all($padrao, $texto, $m);
        foreach ($m[1] as $achado) {
            $doc = preg_replace('/\D/', '', $achado);
            if (publico_dv_valido($doc) && !in_array($doc, $ficticios, true)) {
                throw new FalhaDeTeste("$arquivo: CPF/CNPJ válido fora da lista de fictícios: $achado");
            }
        }
    }
}

// Comandos de operação da API e de infraestrutura de servidor: não cabem no
// kit público, nem na prosa nem em comentário. O kit só usa php, curl e gh
// (workflows) e as macros do ScriptCase.
function publico_comandos_de_operacao()
{
    $grupos = 'prestador|token|certificado|tabela|nota|webhook|sefin|cancelamento|elegibilidade'
        . '|analise-fiscal|classificacao-ibscbs';
    $acoes = 'cadastrar|atualizar|alterar|listar|mostrar|gerar|revogar|importar|carregar|reenfileirar'
        . '|reenviar|retomar|consultar|contagem|historico|capturar-documental|ensaiar-dps'
        . '|verificar-conectividade|verificar-pacote|rotacionar-webhook-token';
    return array(
        '/\bdocker\b|\bdocker-compose\b|\bcompose\s+(?:up|down|exec|run|logs|ps|pull|build)\b/i' => 'comando de infraestrutura (docker/compose)',
        '#\bnode\s+\S*dist/|\bdist/cli\b#i' => 'CLI de operação da API (node dist/cli)',
        '/\b(?:' . $grupos . ')\s+(?:' . $acoes . ')\b/i' => 'comando da CLI de operação da API',
        '/\b(?:cli|lwnfse)\s+migrate\b|\bmigrate\s+(?:up|down|status)\b/i' => 'comando da CLI de operação da API (migrate)',
        '/\b(?:rotacionar-webhook-token|reenfileirar|ensaiar-dps|capturar-documental|verificar-conectividade|verificar-pacote)\b/i'
            => 'comando da CLI de operação da API',
        '/\b(?:npm|pnpm|yarn)\s+(?:run|ci|install|exec|start|test)\b|\bnpx\b/i' => 'comando de build da API (npm)',
        '/\b(?:systemctl|journalctl|service\s+\S+\s+(?:start|stop|restart|status))\b/i' => 'comando de servidor (systemctl)',
        '/\b(?:psql|pg_dump|pg_restore|scp|rsync)\b/i' => 'comando de servidor ou banco da API',
    );
}

function teste_publico_sem_token_nem_infraestrutura()
{
    $proprio = 'tests/conteudo_publico_teste.php';
    foreach (publico_arquivos_de_texto() as $arquivo => $texto) {
        if ($arquivo === $proprio) {
            continue; // este arquivo contém os padrões procurados
        }
        foreach (array(
            '/lwn_[A-Za-z0-9]{6,}/' => 'formato de token real',
            '/\bVPS\b/i' => 'servidor (VPS)',
            '/\bssh\b/i' => 'acesso a servidor (ssh)',
            '/\bsudo\b/' => 'comando de servidor (sudo)',
            '#(?<![\w.])/opt/#' => 'caminho de servidor',
            '/\b(?:10|127)\.\d{1,3}\.\d{1,3}\.\d{1,3}\b|\b192\.168\.\d{1,3}\.\d{1,3}\b|\b172\.(?:1[6-9]|2\d|3[01])\.\d{1,3}\.\d{1,3}\b/' => 'endereço IP interno',
            '/BEGIN [A-Z ]*PRIVATE KEY/' => 'chave privada',
        ) + publico_comandos_de_operacao() as $padrao => $motivo) {
            confere(preg_match($padrao, $texto) === 0, "$arquivo: $motivo");
        }
        preg_match_all('#https?://([A-Za-z0-9.\-]+)#', $texto, $m);
        foreach ($m[1] as $host) {
            $host = strtolower(trim($host, '.'));
            if (preg_match('/[a-z]/', $host) !== 1) {
                continue; // "https://" citado em texto, sem endereço
            }
            $aceito = false;
            foreach (publico_dominios_aceitos() as $dominio) {
                if ($host === $dominio || substr($host, -strlen('.' . $dominio)) === '.' . $dominio) {
                    $aceito = true;
                }
            }
            confere($aceito, "$arquivo: endereço fora dos domínios públicos aceitos: $host");
        }
    }
}

function teste_publico_ddl_sem_token_e_chaves_novas_desligadas()
{
    $ddl = ler_do_kit('banco/lwnfse_core.sql');
    preg_match_all("/\(\s*5,\s*'(LWNFSE_[A-Z_]+)',\s*'([^']*)'/", $ddl, $m, PREG_SET_ORDER);
    confere(count($m) > 20, 'configuração inicial do DDL não encontrada');
    $valores = array();
    foreach ($m as $linha) {
        $valores[$linha[1]] = $linha[2];
    }
    foreach ($valores as $chave => $valor) {
        if (strpos($chave, 'LWNFSE_TOKEN_') === 0) {
            confere_igual('', $valor, "DDL grava valor em $chave");
        }
    }
    foreach (array_keys(fixture_cfg_chaves_novas_desligadas()) as $chave) {
        confere(array_key_exists($chave, $valores), "DDL sem a chave nova $chave");
        confere(in_array($valores[$chave], array('', '0'), true), "chave nova $chave nasce ligada no DDL");
    }
    confere(stripos($ddl, 'Apague antes de entregar') !== false, 'dados de exemplo sem o aviso de apagar');
}

// Em prosa (comentário, mensagem, documentação) a API se chama API LideraNota.
// O nome interno só fica em identificador técnico: lwnfse_*, LWNFSE_*,
// X-Lwnfse-Token, nomes de arquivo e de aplicação (lwnfse_core.sql,
// lwnfseEventoGrid), o registro 'lwnfse' da tabela api, e só na linha
// (5, 'lwnfse', ...) do DDL, e o endereço do repositório da API, e só no
// teste dos workflows, que confere que eles não o acessam. A palavra
// solta, sem letra, dígito, _ ou - encostados, é prosa.
//
// Devolve a linha do primeiro uso em prosa, ou null.
function publico_nome_interno_em_prosa($arquivo, $texto)
{
    if ($arquivo === 'banco/lwnfse_core.sql') {
        // Registro da tabela api: só o INSERT da linha 5.
        $texto = preg_replace("/^(\s*\(5,\s*)'lwnfse'(,)/m", "$1'xxxxxx'$2", $texto);
    }
    if ($arquivo === 'tests/vigilancia_teste.php') {
        // O teste dos workflows procura o endereço do repositório da API.
        $texto = str_replace("'LideraWeb/lwnfse'", "'LideraWeb/xxxxxx'", $texto);
    }
    if (preg_match('/(?<![A-Za-z0-9_\-])lwnfse(?![A-Za-z0-9_\-]|\.[A-Za-z])/i', $texto, $m, PREG_OFFSET_CAPTURE) === 1) {
        return substr_count(substr($texto, 0, $m[0][1]), "\n") + 1;
    }
    return null;
}

function teste_publico_sem_nome_interno_em_prosa()
{
    $proprio = 'tests/conteudo_publico_teste.php';
    foreach (publico_arquivos_de_texto() as $arquivo => $texto) {
        if ($arquivo === $proprio) {
            continue; // este arquivo contém o padrão procurado
        }
        $linha = publico_nome_interno_em_prosa($arquivo, $texto);
        if ($linha !== null) {
            throw new FalhaDeTeste("$arquivo:$linha: nome interno em prosa (use API LideraNota)");
        }
    }
}

// As duas brechas da primeira versão do teste não passam mais: o registro
// entre aspas fora da linha do DDL e o endereço do repositório fora do
// teste dos workflows. Identificadores técnicos continuam aceitos.
function teste_publico_nome_interno_mutacoes()
{
    $reprovam = array(
        'README.md' => "A API 'lwnfse' responde em JSON.",
        'docs/migracao.md' => 'Veja https://github.com/LideraWeb/lwnfse para detalhes.',
        'banco/lwnfse_core.sql' => "-- o registro 'lwnfse' da tabela api",
        'banco/migracao-1.1.0.sql' => "  (5, 'lwnfse', 'API'),",
        'tests/vigilancia_teste.php' => 'https://github.com/LideraWeb/lwnfse',
        'CHANGELOG.md' => 'Chamadas à lwnfse.',
        'biblioteca/lwNFSE_core.php' => '// erro da lwnfse',
    );
    foreach ($reprovam as $arquivo => $texto) {
        confere(publico_nome_interno_em_prosa($arquivo, $texto) !== null, "deveria reprovar em $arquivo: $texto");
    }
    $passam = array(
        'banco/lwnfse_core.sql' => "  (5, 'lwnfse', 'API de emissao de NFS-e Nacional');",
        'tests/vigilancia_teste.php' => "confere(stripos(\$todos, 'LideraWeb/lwnfse') === false, 'x');",
        'README.md' => 'lwnfse_versao(), LWNFSE_TOKEN_API, X-Lwnfse-Token, lwnfseEventoGrid, banco/lwnfse_core.sql, lwnfse-token',
    );
    foreach ($passam as $arquivo => $texto) {
        confere(publico_nome_interno_em_prosa($arquivo, $texto) === null, "deveria passar em $arquivo: $texto");
    }
}

// Rótulos de processo interno não vão ao repositório público: a palavra
// que nomeia o item de trabalho interno, em qualquer grafia (com ou sem
// espaço, com sublinhado, em maiúsculas); rótulo de regra interna (as
// letras RL seguidas de número, com ou sem separador); rótulo de decisão
// de arquitetura (AD, sigla ou número e número, separados por hífen) e
// de item de decisão (D maiúsculo seguido de 1 ou 2 dígitos, isolado); e
// e-mail fora do domínio de exemplo. O único e-mail real aceito é o
// contato institucional.
//
// Este arquivo também é varrido: as cadeias das mutações abaixo são
// montadas por partes e nenhuma aparece inteira no texto.
function publico_rotulo_interno($texto)
{
    $padroes = array(
        '/(?<![A-Za-z])stor(?:y|ies)(?![A-Za-z])/i' => 'palavra que nomeia item de trabalho interno',
        '/(?<![A-Za-z0-9])RL[-_ ]?\d+/i' => 'rótulo de regra interna',
        '/(?<![A-Za-z0-9])AD[-_](?:[A-Za-z]+|\d+(?:\.\d+)*)[-_]\d+/i' => 'rótulo de decisão de arquitetura',
        '/(?<![A-Za-z0-9_.\-])D\d{1,2}x?(?![A-Za-z0-9_])/' => 'rótulo de item de decisão',
    );
    foreach ($padroes as $padrao => $motivo) {
        if (preg_match($padrao, $texto) === 1) {
            return $motivo;
        }
    }
    preg_match_all('/[A-Za-z0-9._%+\-]+@([A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+)/', $texto, $m, PREG_SET_ORDER);
    foreach ($m as $email) {
        $dominio = strtolower($email[1]);
        if ($dominio === 'example.com' || substr($dominio, -strlen('.example.com')) === '.example.com') {
            continue;
        }
        if (strtolower($email[0]) === 'contato@lideraweb.com.br') {
            continue;
        }
        return 'e-mail fora de example.com: ' . $email[0];
    }
    return null;
}

function teste_publico_sem_rotulos_internos()
{
    foreach (publico_arquivos_de_texto() as $arquivo => $texto) {
        $motivo = publico_rotulo_interno($texto);
        confere($motivo === null, "$arquivo: $motivo");
    }
}

// Mutações: os achados que as guardas anteriores deixavam passar
// reprovam; identificadores, siglas e endereços de exemplo continuam
// aceitos. As partes ficam separadas para que este arquivo passe na
// própria varredura.
function teste_publico_rotulos_internos_mutacoes()
{
    $item = 'Sto' . 'ry';
    $itens = 'Sto' . 'ries';
    $regra = 'R' . 'L';
    $decisao = 'A' . 'D';
    $d = 'D';
    $arroba = '@';
    $reprovam = array(
        $item . ' 8.8.',
        'Ver a ' . strtolower($item) . ' 8.8 do projeto.',
        $item . '8.8',
        strtoupper($item) . '_8_8',
        strtolower($item) . ' 8.8',
        $itens . ' do épico.',
        'Mesma regra da ' . $regra . '-33.',
        $regra . '33',
        $regra . '_33',
        $regra . ' 33',
        strtolower($regra) . '-07 retirada',
        'Conforme a ' . $decisao . '-KIT-01.',
        $decisao . '-9.3-01',
        strtolower($decisao) . '-kit-01',
        'Conforme a ' . $d . '27.',
        'Decisões ' . $d . '24 a ' . $d . '30.',
        'Leitura da ' . $d . '2x.',
        $d . '15.1',
        'Contato: pessoa.real' . $arroba . 'provedor.com.br',
        'pessoa' . $arroba . 'lideraweb.com.br',
        'suporte' . $arroba . 'exemplo.com',
    );
    foreach ($reprovam as $texto) {
        confere(publico_rotulo_interno($texto) !== null, "deveria reprovar: $texto");
    }
    // As mesmas mutações dentro dos arquivos reais do kit.
    $nosArquivos = array(
        array('CHANGELOG.md', "\n" . $item . " 8.8.\n"),
        array('docs/migracao.md', "\nConforme a " . $item . "8.8.\n"),
        array('docs/migracao.md', "\nMesma regra da " . $regra . "33.\n"),
        array('README.md', "\nConforme a " . $decisao . "-KIT-01.\n"),
        array('CHANGELOG.md', "\nLeitura da " . $d . "27.\n"),
        array('CHANGELOG.md', "\nContato: pessoa.real" . $arroba . "provedor.com.br\n"),
    );
    foreach ($nosArquivos as $mutacao) {
        confere(publico_rotulo_interno(ler_do_kit($mutacao[0]) . $mutacao[1]) !== null,
            'deveria reprovar ' . $mutacao[0] . ' com: ' . trim($mutacao[1]));
    }
    $passam = array(
        'contato@example.com, financeiro@example.com e pessoa@sub.example.com',
        'contato@lideraweb.com.br',
        'history, storyboard, URL-33, HTML-5, CURL-7, CURL_7, url33',
        'ADD-KIT-01, LOAD-1-2, AD-HOC, DD27, ID27, D123, d27, x-D27, v1.D2',
        'TSDec15V2, TSDec1V2, DECIMAL(7,4), php:8.2-cli',
        '@$variavel, $a@b, "@" e o operador @ do PHP',
    );
    foreach ($passam as $texto) {
        confere(publico_rotulo_interno($texto) === null, "deveria passar: $texto");
    }
}

// O guia de migração, o script de banco e a cópia do contrato entram na
// varredura de conteúdo público como qualquer arquivo do kit.
function teste_publico_varredura_inclui_guia_e_migracao()
{
    $varridos = array_keys(publico_arquivos_de_texto());
    foreach (array('docs/migracao.md', 'banco/migracao-1.1.0.sql', 'docs/estrutura-das-aplicacoes.md',
        'tests/fixtures/contrato-nota-v0.16.0.json', 'tools/campos_do_contrato.php') as $arquivo) {
        confere(in_array($arquivo, $varridos, true), "$arquivo fora da varredura de conteúdo público");
    }
}
