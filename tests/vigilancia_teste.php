<?php
// T9 — Vigilância do contrato: comparação semântica, uma issue por versão,
// sem duplicar. Sem rede: o contrato é uma fixture.

require_once dirname(__DIR__) . '/tools/vigiar_contrato.php';

function vigilancia_manifesto($maxima)
{
    return "x\n```manifesto\nversao-kit: 1.0.0\napi-minima: v0.15.0\napi-maxima-testada: $maxima\n```\n";
}

function vigilancia_openapi($versao)
{
    return json_encode(array('openapi' => '3.1.0', 'info' => array('title' => 'API', 'version' => $versao)));
}

function teste_vigilancia_comparacao_semantica()
{
    confere_igual(-1, vigiar_comparar(vigiar_versao('0.9.0'), vigiar_versao('0.10.0')), '0.9.0 < 0.10.0');
    confere_igual(1, vigiar_comparar(vigiar_versao('v1.0.0'), vigiar_versao('0.99.99')), '1.0.0 > 0.99.99');
    confere_igual(0, vigiar_comparar(vigiar_versao('v0.15.0'), vigiar_versao('0.15.0')), 'com e sem v');
    confere_igual(null, vigiar_versao('0.15'), 'versão incompleta');
}

function teste_vigilancia_decide()
{
    $m = vigilancia_manifesto('v0.15.0');
    confere_igual(array('criar' => null), vigiar_decidir(vigilancia_openapi('0.14.0'), $m, array()), 'abaixo da máxima');
    confere_igual(array('criar' => null), vigiar_decidir(vigilancia_openapi('0.15.0'), $m, array()), 'igual à máxima');
    $r = vigiar_decidir(vigilancia_openapi('0.16.0'), $m, array('outra issue'));
    confere_igual(vigiar_titulo('v0.16.0'), $r['criar'], 'acima da máxima abre issue');
    confere_igual(array('criar' => null), vigiar_decidir(vigilancia_openapi('0.16.0'), $m, array(vigiar_titulo('v0.16.0'))),
        'issue já existe (aberta ou fechada): não duplica');
    $r = vigiar_decidir(vigilancia_openapi('0.17.0'), $m, array(vigiar_titulo('v0.16.0')));
    confere_igual(vigiar_titulo('v0.17.0'), $r['criar'], 'uma issue por versão');
    confere_igual(array('criar' => null), vigiar_decidir(vigilancia_openapi('0.9.0'),
        vigilancia_manifesto('v0.10.0'), array()), 'comparação não é por texto');
    confere(isset(vigiar_decidir('{}', $m, array())['erro']), 'contrato sem info.version');
    confere(isset(vigiar_decidir(vigilancia_openapi('0.16.0'), 'sem bloco', array())['erro']), 'manifesto inválido');
}

function teste_vigilancia_usa_o_manifesto_do_kit()
{
    $r = vigiar_decidir(vigilancia_openapi('99.0.0'), ler_do_kit('MANIFESTO.md'), array());
    confere(isset($r['criar']) && $r['criar'] !== null, 'MANIFESTO.md do kit legível pela vigilância');
}

// Permissões do workflow, como array escopo => nível. Só aceita UM bloco
// permissions, no nível do workflow, em forma de mapa: permissão por job,
// atalho (read-all, write-all), bloco vazio ou linha do bloco fora da forma
// "chave: valor" (com ou sem aspas) fazem o teste falhar.
function vigilancia_permissoes($yml)
{
    $linhas = preg_split('/\R/', $yml);
    $blocos = 0;
    $permissoes = array();
    foreach ($linhas as $i => $linha) {
        if (preg_match('/^(\s*)permissions\s*:(.*)$/', $linha, $m) !== 1) {
            continue;
        }
        $blocos++;
        confere($m[1] === '', 'permissions fora do nível do workflow (por job)');
        confere(trim(preg_replace('/#.*$/', '', $m[2])) === '', 'permissions em forma de atalho: ' . trim($m[2]));
        for ($j = $i + 1; $j < count($linhas); $j++) {
            $item = preg_replace('/\s*#.*$/', '', $linhas[$j]);
            if (trim($item) === '') {
                continue;
            }
            if (preg_match('/^\S/', $item) === 1) {
                break; // linha sem indentação: fim do bloco
            }
            // Toda linha indentada do bloco é uma permissão; chave e valor
            // podem vir entre aspas simples ou duplas (YAML válido). Linha
            // que não se reconhece reprova, em vez de encerrar a leitura.
            confere(preg_match('/^\s+(["\']?)([a-z-]+)\1\s*:\s*(["\']?)([a-z-]+)\3\s*$/', $item, $p) === 1,
                'linha não reconhecida no bloco permissions: ' . trim($item));
            confere(!isset($permissoes[$p[2]]), 'permissão repetida: ' . $p[2]);
            $permissoes[$p[2]] = $p[4];
        }
    }
    confere_igual(1, $blocos, 'workflow deve ter exatamente um bloco permissions');
    ksort($permissoes);
    return $permissoes;
}

function teste_ci_de_pr_so_le_o_codigo()
{
    confere_igual(array('contents' => 'read'), vigilancia_permissoes(ler_do_kit('.github/workflows/pr.yml')),
        'CI de PR com permissões diferentes de contents: read');
}

function teste_vigilancia_workflow_sem_segredo()
{
    $yml = ler_do_kit('.github/workflows/vigilancia-contrato.yml');
    confere(strpos($yml, 'secrets.') === false, 'workflow usa segredo configurado');
    confere(preg_match('/schedule:/', $yml) === 1 && strpos($yml, 'workflow_dispatch') !== false, 'agenda semanal e sob demanda');
    confere(strpos($yml, 'https://docs.nfse.lideraweb.com/referencia/openapi.json') !== false, 'lê o contrato publicado');
    confere_igual(array('contents' => 'read', 'issues' => 'write'), vigilancia_permissoes($yml),
        'vigilância com permissões diferentes das mínimas');
    $todos = $yml . ler_do_kit('.github/workflows/pr.yml');
    confere(stripos($todos, 'LideraWeb/lwnfse') === false && stripos($todos, 'repository: ') === false,
        'workflow acessa outro repositório');
    confere(strpos(ler_do_kit('.github/workflows/pr.yml'), 'secrets.') === false, 'CI de PR usa segredo');
}
