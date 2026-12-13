<?php
// vigiar_contrato.php — decide se a versão do contrato publicado pede uma
// issue nova no repositório do kit.
//
// USO
//   php tools/vigiar_contrato.php <openapi.json> <MANIFESTO.md> <titulos.txt>
//
//   openapi.json  contrato publicado (baixado pela Action, não por aqui)
//   MANIFESTO.md  manifesto do kit (lê api-maxima-testada)
//   titulos.txt   títulos das issues existentes, abertas ou fechadas, um
//                 por linha
//
// SAÍDA
//   Imprime o título da issue a criar e sai com 0, ou não imprime nada e
//   sai com 0 quando não há o que criar. Sai com 2 em entrada inválida.
//
// Este script não acessa a rede nem usa credencial: só lê arquivos. A
// Action baixa o contrato e cria a issue com o token automático do GitHub.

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

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    if (count($argv) !== 4) {
        fwrite(STDERR, "uso: php tools/vigiar_contrato.php <openapi.json> <MANIFESTO.md> <titulos.txt>\n");
        exit(2);
    }
    $openapi = @file_get_contents($argv[1]);
    $manifesto = @file_get_contents($argv[2]);
    $titulos = @file_get_contents($argv[3]);
    if ($openapi === false || $manifesto === false || $titulos === false) {
        fwrite(STDERR, "erro: não foi possível ler os arquivos de entrada\n");
        exit(2);
    }
    $r = vigiar_decidir($openapi, $manifesto, preg_split('/\R/', $titulos));
    if (isset($r['erro'])) {
        fwrite(STDERR, 'erro: ' . $r['erro'] . "\n");
        exit(2);
    }
    if ($r['criar'] !== null) {
        echo $r['criar'], "\n";
    }
    exit(0);
}
