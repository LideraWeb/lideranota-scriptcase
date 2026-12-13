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

// T5 — Sem as colunas novas, a 1.1.0 monta exatamente o que o kit 1.0.0
// montava (fixtures/requisicoes-1.0.0.json, gerada uma vez com a biblioteca
// do kit 1.0.0): corpo, idOperacao e erros, byte a byte. Três situações:
// colunas ausentes da linha, presentes com NULL (o que a view do DDL 1.1.0
// devolve) e presentes com ''.
//
// As colunas citadas em LWNFSE_COLUNAS_V_TOT_TRIB são entrada do kit 1.0.0
// (o formato vTotTrib vindo da apiDetalhe) e ficam com o valor do caso.
function regressao_1_0_0($variante)
{
    $antes = json_decode(ler_do_kit('tests/fixtures/requisicoes-1.0.0.json'), true);
    confere(is_array($antes) && isset($antes['casos']), 'fixture requisicoes-1.0.0.json ilegível');
    $casos = fixture_casos();
    $combinacoes = fixture_combinacoes_cfg();
    $esperados = array();
    foreach ($casos as $nome => $caso) {
        foreach ($combinacoes as $combo => $extra) {
            $esperados[] = $nome . '|' . $combo;
        }
    }
    confere_igual($esperados, array_keys($antes['casos']), 'casos da fixture 1.0.0 e de notas.php divergem');
    $novas = array_merge(fixture_colunas_novas(), fixture_alias_novos());
    foreach ($casos as $nome => $caso) {
        foreach ($combinacoes as $combo => $extra) {
            $cfg = array_merge($caso[1], $extra);
            $nota = $caso[0];
            $entrada = array_map('trim', explode(',', (string) lwnfse_cfg($cfg, 'LWNFSE_COLUNAS_V_TOT_TRIB', '')));
            foreach ($novas as $coluna) {
                if ($variante === 'ausentes') {
                    if (!in_array($coluna, $entrada, true)) {
                        unset($nota[$coluna]);
                    }
                } elseif (!in_array($coluna, $entrada, true)) {
                    $nota[$coluna] = ($variante === 'null') ? null : '';
                }
            }
            $r = lwnfse_montar_nota($nota, $cfg);
            $esperado = $antes['casos'][$nome . '|' . $combo];
            $rotulo = "colunas $variante, $nome|$combo";
            confere_igual($esperado['ok'], $r['ok'], "$rotulo: ok");
            confere_igual($esperado['idOperacao'], $r['idOperacao'], "$rotulo: idOperacao");
            confere_igual($esperado['erros'], $r['erros'], "$rotulo: erros");
            confere_igual($esperado['corpo'], lwnfse_json($r['nota']), "$rotulo: corpo da requisição");
        }
    }
}

function teste_regressao_1_0_0_colunas_novas_ausentes()
{
    regressao_1_0_0('ausentes');
}

function teste_regressao_1_0_0_colunas_novas_null()
{
    regressao_1_0_0('null');
}

function teste_regressao_1_0_0_colunas_novas_vazias()
{
    regressao_1_0_0('vazias');
}

// A biblioteca não cita coluna nova em SQL: lê a view por SELECT * e
// lwnfse_campo(). Uma view de sistema que não as expõe continua valendo.
function teste_regressao_biblioteca_nao_cita_coluna_nova_em_sql()
{
    $biblioteca = ler_do_kit('biblioteca/lwNFSE_core.php');
    preg_match_all('/"(?:SELECT|UPDATE|INSERT)[^"]*"/i', $biblioteca, $sqls);
    preg_match_all("/'(?:SELECT|UPDATE|INSERT)[^']*'/i", $biblioteca, $sqls2);
    $texto = implode("\n", array_merge($sqls[0], $sqls2[0]));
    foreach (array_merge(fixture_colunas_novas(), fixture_alias_novos()) as $coluna) {
        confere(stripos($texto, $coluna) === false, "coluna nova $coluna citada em SQL da biblioteca");
    }
}
