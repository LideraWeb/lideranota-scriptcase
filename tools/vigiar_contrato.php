<?php
// vigiar_contrato.php — decide se a versão do contrato publicado pede uma
// issue nova no repositório do kit.
//
// USO
//   php tools/vigiar_contrato.php <openapi.json> <MANIFESTO.md> <titulos.txt> [<copia.json>]
//
//   openapi.json  contrato publicado (baixado pela Action, não por aqui)
//   MANIFESTO.md  manifesto do kit (lê api-maxima-testada)
//   titulos.txt   títulos das issues existentes, abertas ou fechadas, um
//                 por linha
//   copia.json    cópia dos campos da nota guardada no kit
//                 (tests/fixtures/contrato-nota-v*.json). Quando a versão
//                 publicada é IGUAL à da cópia, os campos da nota do
//                 contrato publicado são extraídos e comparados com ela.
//
// SAÍDA
//   Imprime o título de cada issue a criar, um por linha, e sai com 0; não
//   imprime nada e sai com 0 quando não há o que criar. Sai com 2 em
//   entrada inválida.
//
// Este script não acessa a rede nem usa credencial: só lê arquivos. A
// Action baixa o contrato e cria a issue com o token automático do GitHub.

require_once __DIR__ . '/campos_do_contrato.php';

// Versão no formato v?X.Y.Z (ignora sufixo de pré-lançamento). null se inválida.
function vigiar_versao($texto)
{
    if (!is_string($texto) || preg_match('/^v?(\d+)\.(\d+)\.(\d+)(?:[-+].*)?$/', trim($texto), $m) !== 1) {
        return null;
    }
    return array((int) $m[1], (int) $m[2], (int) $m[3]);
}

// Comparação semântica: -1, 0 ou 1. Nunca por texto ("0.9.0" < "0.10.0").
function vigiar_comparar($a, $b)
{
    for ($i = 0; $i < 3; $i++) {
        if ($a[$i] !== $b[$i]) {
            return ($a[$i] < $b[$i]) ? -1 : 1;
        }
    }
    return 0;
}

// Lê uma chave do bloco ```manifesto do MANIFESTO.md.
function vigiar_manifesto($texto, $chave)
{
    if (preg_match('/```manifesto\s*\n(.*?)\n```/s', (string) $texto, $bloco) !== 1) {
        return null;
    }
    foreach (preg_split('/\R/', $bloco[1]) as $linha) {
        $partes = explode(':', $linha, 2);
        if (count($partes) === 2 && trim($partes[0]) === $chave) {
            return trim($partes[1]);
        }
    }
    return null;
}

// Título da issue de uma versão. Fixo: é por ele que a duplicata é achada.
function vigiar_titulo($versaoPublicada)
{
    return 'Contrato da API ' . $versaoPublicada . ' publicado acima da máxima testada';
}

// Devolve o título a criar ou null.
function vigiar_decidir($openapiJson, $manifesto, $titulosExistentes)
{
    $openapi = json_decode((string) $openapiJson, true);
    if (!is_array($openapi) || !isset($openapi['info']['version'])) {
        return array('erro' => 'contrato sem info.version');
    }
    $publicadaTexto = 'v' . ltrim(trim((string) $openapi['info']['version']), 'v');
    $publicada = vigiar_versao($publicadaTexto);
    $maxima = vigiar_versao((string) vigiar_manifesto($manifesto, 'api-maxima-testada'));
    if ($publicada === null) {
        return array('erro' => 'info.version fora do formato X.Y.Z');
    }
    if ($maxima === null) {
        return array('erro' => 'MANIFESTO.md sem api-maxima-testada válida');
    }
    if (vigiar_comparar($publicada, $maxima) <= 0) {
        return array('criar' => null);
    }
    $titulo = vigiar_titulo($publicadaTexto);
    foreach ($titulosExistentes as $existente) {
        if (trim($existente) === $titulo) {
            return array('criar' => null);
        }
    }
    return array('criar' => $titulo);
}

// Título da issue de divergência entre a cópia e o contrato publicado.
function vigiar_titulo_copia($versao)
{
    return 'Campos da nota do contrato publicado v' . ltrim($versao, 'v') . ' divergem da cópia do kit';
}

// Compara os campos da nota do contrato publicado com a cópia guardada no
// kit, só quando as versões são iguais. Devolve array('criar' => título ou
// null) ou array('erro' => texto).
function vigiar_decidir_copia($openapiJson, $copiaJson, $titulosExistentes)
{
    $copia = json_decode((string) $copiaJson, true);
    if (!is_array($copia) || !isset($copia['versao'], $copia['campos']) || !is_array($copia['campos'])) {
        return array('erro' => 'cópia do contrato ilegível');
    }
    $publicado = campos_do_contrato($openapiJson);
    if (isset($publicado['erro'])) {
        return array('erro' => $publicado['erro']);
    }
    $versaoPublicada = vigiar_versao($publicado['versao']);
    $versaoCopia = vigiar_versao((string) $copia['versao']);
    if ($versaoPublicada === null || $versaoCopia === null) {
        return array('erro' => 'versão do contrato ou da cópia fora do formato X.Y.Z');
    }
    if (vigiar_comparar($versaoPublicada, $versaoCopia) !== 0) {
        return array('criar' => null);
    }
    $esperado = $copia['campos'];
    $obtido = $publicado['campos'];
    ksort($esperado);
    ksort($obtido);
    if ($esperado === $obtido) {
        return array('criar' => null);
    }
    $titulo = vigiar_titulo_copia($publicado['versao']);
    foreach ($titulosExistentes as $existente) {
        if (trim($existente) === $titulo) {
            return array('criar' => null);
        }
    }
    return array('criar' => $titulo);
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    if (count($argv) !== 4 && count($argv) !== 5) {
        fwrite(STDERR, "uso: php tools/vigiar_contrato.php <openapi.json> <MANIFESTO.md> <titulos.txt> [<copia.json>]\n");
        exit(2);
    }
    $openapi = @file_get_contents($argv[1]);
    $manifesto = @file_get_contents($argv[2]);
    $titulos = @file_get_contents($argv[3]);
    $copia = (count($argv) === 5) ? @file_get_contents($argv[4]) : '';
    if ($openapi === false || $manifesto === false || $titulos === false || $copia === false) {
        fwrite(STDERR, "erro: não foi possível ler os arquivos de entrada\n");
        exit(2);
    }
    $listaDeTitulos = preg_split('/\R/', $titulos);
    $decisoes = array(vigiar_decidir($openapi, $manifesto, $listaDeTitulos));
    if (count($argv) === 5) {
        $decisoes[] = vigiar_decidir_copia($openapi, $copia, $listaDeTitulos);
    }
    foreach ($decisoes as $r) {
        if (isset($r['erro'])) {
            fwrite(STDERR, 'erro: ' . $r['erro'] . "\n");
            exit(2);
        }
    }
    foreach ($decisoes as $r) {
        if ($r['criar'] !== null) {
            echo $r['criar'], "\n";
        }
    }
    exit(0);
}
