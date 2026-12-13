<?php
// T2 — Extrator dos campos da nota do contrato: resolve $ref e allOf,
// percorre o item de notas de POST /lotes e devolve a versão e os campos-
// folha com o tipo JSON. Sem rede: o contrato é uma fixture mínima.

require_once dirname(__DIR__) . '/tools/campos_do_contrato.php';

function teste_extrator_campos_da_fixture_minima()
{
    $r = campos_do_contrato(ler_do_kit('tests/fixtures/openapi-minimo.json'));
    confere(!isset($r['erro']), 'extrator falhou: ' . (isset($r['erro']) ? $r['erro'] : ''));
    confere_igual('9.8.7', $r['versao'], 'versao = info.version');
    confere_igual(array(
        'idOperacao' => 'string',
        'valores.valorServico' => 'number',
        'valores.totTrib.pTotTribSN' => 'string',
        'valores.issRetido' => 'boolean',
        'pessoa.documento' => 'string',
        'pessoa.endereco.cep' => 'string',
        'tipo' => 'number',
        'opcional' => 'string',
    ), $r['campos'], 'campos-folha e tipos');
}

function teste_extrator_entradas_invalidas()
{
    confere(isset(campos_do_contrato('não é json')['erro']), 'JSON inválido');
    confere(isset(campos_do_contrato('{"info":{"version":"1.0.0"},"paths":{}}')['erro']), 'sem POST /lotes');
    $semNotas = '{"info":{"version":"1.0.0"},"paths":{"/lotes":{"post":{"requestBody":{"content":'
        . '{"application/json":{"schema":{"type":"object","properties":{}}}}}}}}}';
    confere(isset(campos_do_contrato($semNotas)['erro']), 'corpo sem notas');
}

function teste_extrator_linha_de_comando_gera_a_copia()
{
    list($codigo, $saida) = executar_php(array('tools/campos_do_contrato.php', 'tests/fixtures/openapi-minimo.json'));
    confere_igual(0, $codigo, 'extrator pela linha de comando: ' . $saida);
    $r = json_decode($saida, true);
    confere(is_array($r) && $r['versao'] === '9.8.7' && count($r['campos']) === 8, 'saída do extrator');
    list($codigo, $saida) = executar_php(array('tools/campos_do_contrato.php', 'nao-existe.json'));
    confere_igual(2, $codigo, 'arquivo ausente sai com 2');
}
