<?php
// T9 — As colunas novas da nota nunca são gravadas pela biblioteca: o
// conjunto de colunas que lwnfse_gravar_resultado() escreve é o do kit
// 1.0.0, mesmo com fonteDadosFiscais na resposta da API.

// Colunas do contrato de escrita do kit (as mesmas do kit 1.0.0).
function gravacao_colunas_da_escrita()
{
    $colunas = array('nfsdatahoraevento', 'nfsstatus', 'nfslwstatus', 'nfslwnotaid', 'nfslwloteid', 'nfsidoperacao',
        'nfsapicodigo', 'nfsapimensagem', 'nfsapijson', 'nfserros', 'nfschave', 'nfsnumero', 'nfsrpsserie',
        'nfslwocorridoem', 'nfsapisucesso', 'nfsrpsnumero', 'nfsdtcancelamento');
    sort($colunas);
    return $colunas;
}

function gravacao_colunas_do_update($sql)
{
    confere(preg_match('/^UPDATE notafiscal SET (.*) WHERE nfsid = \d+$/s', $sql, $m) === 1, 'UPDATE fora do padrão: ' . $sql);
    preg_match_all("/(?:^|, )([a-z_]+) = (?:'(?:[^'\\\\]|\\\\.)*'|[^,']+)/", $m[1], $sets);
    $colunas = array_values(array_unique($sets[1]));
    sort($colunas);
    return $colunas;
}

function teste_gravacao_conjunto_de_colunas_do_kit()
{
    // Todas as chaves aceitas, mais chaves com nomes de coluna nova.
    $campos = array('status' => 'Autorizado', 'lwstatus' => 'autorizada', 'notaid' => 'x', 'loteid' => 'y',
        'idoperacao' => 'LW-NFS-1', 'codigo' => null, 'mensagem' => 'ok', 'json' => '{}', 'erros' => null,
        'chave' => 'k', 'numero' => '1', 'rpsserie' => '1', 'ocorridoem' => '2026-12-01 10:00:00.000000',
        'sucesso' => true, 'rpsnumero' => 7, 'cancelamento' => true);
    foreach (array_merge(fixture_colunas_novas(), fixture_alias_novos()) as $coluna) {
        $campos[$coluna] = '1';
    }
    dubles_limpar();
    lwnfse_gravar_resultado(101, $campos);
    confere_igual(1, count($GLOBALS['dubles_sql']), 'uma SQL de gravação');
    confere_igual(gravacao_colunas_da_escrita(), gravacao_colunas_do_update($GLOBALS['dubles_sql'][0]), 'colunas gravadas');
}

function teste_gravacao_resposta_com_fonte_nao_grava_coluna_nova()
{
    $api = array('status' => 'autorizada', 'id' => '7c1e9a4b-2f3d-4e8a-b5c6-1d2e3f4a5b6c', 'idOperacao' => 'LW-NFS-101',
        'numeroNfse' => '1', 'chaveAcesso' => '310620022ABCDEFGHIJKLMN0000000000123261100000K7QZ4',
        'fonteDadosFiscais' => array('emitente' => array('regApTribSN' => 'nota', 'inscricaoMunicipal' => 'nota'),
            'valores' => array('totTrib' => 'nota'), 'ibsCbs' => array('enviar' => 'cadastro')),
        'valores' => array('tribFed' => array('vRetCP' => '1.00'), 'tpRetISSQN' => 2),
        'intermediario' => array('documento' => '12345678909', 'nome' => 'X'));
    $campos = lwnfse_campos_da_nota($api, fixture_cfg_base());
    dubles_limpar();
    lwnfse_gravar_resultado(101, $campos);
    $colunas = gravacao_colunas_do_update($GLOBALS['dubles_sql'][0]);
    foreach (array_merge(fixture_colunas_novas(), fixture_alias_novos()) as $coluna) {
        confere(!in_array($coluna, $colunas, true), "coluna nova $coluna gravada");
    }
    confere(array_diff($colunas, gravacao_colunas_da_escrita()) === array(), 'coluna fora do contrato de escrita gravada');
}
