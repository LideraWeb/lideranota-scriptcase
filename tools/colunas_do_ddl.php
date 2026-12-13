<?php
// colunas_do_ddl.php — extrai os nomes de coluna de banco/lwnfse_core.sql,
// um por linha, para o --campos-arquivo do scriptcase_lint.php.
//
// USO
//   php tools/colunas_do_ddl.php [banco/lwnfse_core.sql] > colunas.txt
//
// Lê só as definições dentro de CREATE TABLE (linhas que começam com um
// nome entre crases) e os alias da view (AS `nome`). Ignora KEY,
// CONSTRAINT e comentários. Saída ordenada e sem repetição.

function colunas_do_ddl($sql)
{
    $nomes = array();
    $dentroDeTabela = false;
    foreach (preg_split('/\R/', $sql) as $linha) {
        $limpa = trim($linha);
        if (preg_match('/^CREATE\s+TABLE\b/i', $limpa) === 1) {
            $dentroDeTabela = true;
            continue;
        }
        if ($dentroDeTabela && preg_match('/^\)/', $limpa) === 1) {
            $dentroDeTabela = false;
            continue;
        }
        if ($dentroDeTabela && preg_match('/^`([A-Za-z0-9_]+)`\s+[A-Za-z]/', $limpa, $m) === 1) {
            $nomes[strtolower($m[1])] = true;
        }
        if (preg_match_all('/\bAS\s+`([A-Za-z0-9_]+)`/i', $limpa, $alias) > 0) {
            foreach ($alias[1] as $nome) {
                $nomes[strtolower($nome)] = true;
            }
        }
    }
    $lista = array_keys($nomes);
    sort($lista);
    return $lista;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    $arquivo = isset($argv[1]) ? $argv[1] : __DIR__ . '/../banco/lwnfse_core.sql';
    $sql = @file_get_contents($arquivo);
    if ($sql === false) {
        fwrite(STDERR, "erro: não foi possível ler $arquivo\n");
        exit(2);
    }
    $lista = colunas_do_ddl($sql);
    if (!$lista) {
        fwrite(STDERR, "erro: nenhuma coluna encontrada em $arquivo\n");
        exit(1);
    }
    echo implode("\n", $lista), "\n";
}
