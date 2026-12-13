<?php
// T2 — Com as chaves novas desligadas, lwnfse_montar_nota() produz a mesma
// requisição que a biblioteca anterior ao kit 1.0.0, byte a byte.
//
// A saída esperada (fixtures/requisicoes-antes.json) foi gerada uma vez pela
// biblioteca anterior, com as notas de fixtures/notas.php; a biblioteca
// antiga não faz parte do kit.

function regressao_comparar($cfgExtra, $rotulo)
{
    $antes = json_decode(ler_do_kit('tests/fixtures/requisicoes-antes.json'), true);
    confere(is_array($antes) && isset($antes['casos']), 'fixture requisicoes-antes.json ilegível');
    $casos = fixture_casos();
    confere_igual(array_keys($antes['casos']), array_keys($casos), 'casos da fixture e de notas.php divergem');
    foreach ($casos as $nome => $caso) {
        $r = lwnfse_montar_nota($caso[0], array_merge($caso[1], $cfgExtra));
        $esperado = $antes['casos'][$nome];
        confere_igual($esperado['ok'], $r['ok'], "$rotulo, $nome: ok");
        confere_igual($esperado['idOperacao'], $r['idOperacao'], "$rotulo, $nome: idOperacao");
        confere_igual($esperado['erros'], $r['erros'], "$rotulo, $nome: erros");
        confere_igual($esperado['corpo'], lwnfse_json($r['nota']), "$rotulo, $nome: corpo da requisição");
    }
}

function teste_regressao_sem_as_chaves_novas()
{
    regressao_comparar(array(), 'sem as chaves');
}

function teste_regressao_com_as_chaves_novas_como_o_ddl_grava()
{
    regressao_comparar(fixture_cfg_chaves_novas_desligadas(), 'chaves do DDL');
}
