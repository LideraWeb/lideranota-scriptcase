<?php
// campos_do_contrato.php — extrai do contrato da API (OpenAPI em JSON) os
// campos-folha da nota do corpo de POST /lotes, com o tipo JSON de cada um.
//
// USO
//   php tools/campos_do_contrato.php <openapi.json> > campos.json
//
// SAÍDA
//   JSON com "versao" (o info.version do contrato) e "campos" (caminho do
//   campo-folha -> tipo JSON: string, number, integer ou boolean), na ordem
//   em que aparecem no contrato. Sai com 2 em entrada inválida.
//
// Só lê o arquivo: não acessa a rede. Resolve $ref locais (#/...) e allOf.
// A cópia guardada no kit (tests/fixtures/contrato-nota-v*.json) é a saída
// deste script; o contrato inteiro nunca entra no repositório.

// Resolve um $ref local ("#/components/schemas/Nota"). null se não achar.
function contrato_ref($raiz, $ref)
{
    if (!is_string($ref) || strpos($ref, '#/') !== 0) {
        return null;
    }
    $no = $raiz;
    foreach (explode('/', substr($ref, 2)) as $parte) {
        $parte = str_replace(array('~1', '~0'), array('/', '~'), $parte);
        if (!is_array($no) || !array_key_exists($parte, $no)) {
            return null;
        }
        $no = $no[$parte];
    }
    return is_array($no) ? $no : null;
}

// Esquema com $ref e allOf resolvidos (allOf vira a união das propriedades).
function contrato_resolver($raiz, $esquema, $profundidade = 0)
{
    if ($profundidade > 50 || !is_array($esquema)) {
        return array();
    }
    if (isset($esquema['$ref'])) {
        $alvo = contrato_ref($raiz, $esquema['$ref']);
        $resto = $esquema;
        unset($resto['$ref']);
        return array_replace(contrato_resolver($raiz, $alvo === null ? array() : $alvo, $profundidade + 1), $resto);
    }
    if (isset($esquema['allOf']) && is_array($esquema['allOf'])) {
        $unido = $esquema;
        unset($unido['allOf']);
        foreach ($esquema['allOf'] as $parte) {
            $parte = contrato_resolver($raiz, $parte, $profundidade + 1);
            if (isset($parte['properties']) && is_array($parte['properties'])) {
                $unido['properties'] = array_merge(isset($unido['properties']) ? $unido['properties'] : array(),
                    $parte['properties']);
            }
            if (!isset($unido['type']) && isset($parte['type'])) {
                $unido['type'] = $parte['type'];
            }
        }
        return $unido;
    }
    return $esquema;
}

// Tipo JSON de um campo-folha: o "type" declarado, ou o deduzido do enum.
function contrato_tipo($esquema)
{
    if (isset($esquema['type'])) {
        $tipo = $esquema['type'];
        if (is_array($tipo)) {
            $tipo = array_values(array_diff($tipo, array('null')));
            $tipo = count($tipo) === 1 ? $tipo[0] : implode('|', $tipo);
        }
        return (string) $tipo;
    }
    if (isset($esquema['enum']) && is_array($esquema['enum']) && $esquema['enum']) {
        $primeiro = $esquema['enum'][0];
        return is_bool($primeiro) ? 'boolean' : (is_string($primeiro) ? 'string' : 'number');
    }
    return 'desconhecido';
}

function contrato_folhas($raiz, $esquema, $prefixo, &$campos)
{
    $esquema = contrato_resolver($raiz, $esquema);
    if (isset($esquema['properties']) && is_array($esquema['properties'])) {
        foreach ($esquema['properties'] as $nome => $filho) {
            contrato_folhas($raiz, $filho, $prefixo === '' ? $nome : $prefixo . '.' . $nome, $campos);
        }
        return;
    }
    $campos[$prefixo] = contrato_tipo($esquema);
}

// Devolve array('versao' => string, 'campos' => array) ou array('erro' => string).
function campos_do_contrato($openapiJson)
{
    $raiz = json_decode((string) $openapiJson, true);
    if (!is_array($raiz) || !isset($raiz['info']['version']) || !isset($raiz['paths']) || !is_array($raiz['paths'])) {
        return array('erro' => 'contrato sem info.version ou sem paths');
    }
    $operacao = null;
    foreach ($raiz['paths'] as $caminho => $item) {
        if (preg_match('#(^|/)lotes$#', (string) $caminho) === 1 && isset($item['post'])) {
            $operacao = $item['post'];
            break;
        }
    }
    if ($operacao === null || !isset($operacao['requestBody'])) {
        return array('erro' => 'contrato sem POST /lotes com corpo');
    }
    $corpo = contrato_resolver($raiz, $operacao['requestBody']);
    if (!isset($corpo['content']['application/json']['schema'])) {
        return array('erro' => 'POST /lotes sem corpo application/json');
    }
    $lote = contrato_resolver($raiz, $corpo['content']['application/json']['schema']);
    if (!isset($lote['properties']['notas'])) {
        return array('erro' => 'corpo de POST /lotes sem notas');
    }
    $notas = contrato_resolver($raiz, $lote['properties']['notas']);
    if (!isset($notas['items'])) {
        return array('erro' => 'notas sem items');
    }
    $campos = array();
    contrato_folhas($raiz, $notas['items'], '', $campos);
    if (!$campos || isset($campos[''])) {
        return array('erro' => 'item de notas sem propriedades');
    }
    return array('versao' => (string) $raiz['info']['version'], 'campos' => $campos);
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    if (count($argv) !== 2) {
        fwrite(STDERR, "uso: php tools/campos_do_contrato.php <openapi.json>\n");
        exit(2);
    }
    $openapi = @file_get_contents($argv[1]);
    if ($openapi === false) {
        fwrite(STDERR, "erro: não foi possível ler $argv[1]\n");
        exit(2);
    }
    $r = campos_do_contrato($openapi);
    if (isset($r['erro'])) {
        fwrite(STDERR, 'erro: ' . $r['erro'] . "\n");
        exit(2);
    }
    echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}
