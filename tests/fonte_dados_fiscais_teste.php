<?php
// T5 — fonteDadosFiscais na consulta e no webhook: com o campo, sem o
// campo, null e objeto parcial, sem aviso nem erro.

function fonte_variantes()
{
    return array(
        'completo' => array(array('fonteDadosFiscais' => array(
            'emitente' => array('regApTribSN' => 'cadastro', 'enviarInscricaoMunicipal' => 'nota', 'inscricaoMunicipal' => 'nota'),
            'valores' => array('totTrib' => 'nota'),
            'servico' => array('codigoMunicipioPrestacao' => 'cadastro'),
            'ibsCbs' => array('enviar' => 'cadastro'),
        )), array('emitente.regApTribSN' => 'cadastro', 'emitente.enviarInscricaoMunicipal' => 'nota',
            'emitente.inscricaoMunicipal' => 'nota', 'valores.totTrib' => 'nota',
            'servico.codigoMunicipioPrestacao' => 'cadastro', 'ibsCbs.enviar' => 'cadastro')),
        'ausente' => array(array(), array()),
        'null' => array(array('fonteDadosFiscais' => null), array()),
        'parcial' => array(array('fonteDadosFiscais' => array('emitente' => array('regApTribSN' => 'nota'),
            'valores' => null, 'ibsCbs' => 'texto', 'servico' => array('codigoNbs' => 'outra'))),
            array('emitente.regApTribSN' => 'nota')),
        'fora_do_formato' => array(array('fonteDadosFiscais' => 'nota'), array()),
    );
}

function teste_fonte_na_consulta()
{
    foreach (fonte_variantes() as $nome => $v) {
        $api = array_merge(array('status' => 'autorizada', 'id' => '7c1e9a4b-2f3d-4e8a-b5c6-1d2e3f4a5b6c',
            'idOperacao' => 'LW-NFS-101', 'numeroNfse' => '1'), $v[0]);
        $campos = lwnfse_campos_da_nota($api, fixture_cfg_base());
        confere_igual($v[1], $campos['fonteDadosFiscais'], "consulta, $nome");
        confere(!isset($campos['fonteDadosFiscais']) || is_array($campos['fonteDadosFiscais']), "consulta, $nome: tipo");
    }
}

function teste_fonte_da_nota_gravada()
{
    foreach (fonte_variantes() as $nome => $v) {
        $api = array_merge(array('status' => 'autorizada'), $v[0]);
        confere_igual($v[1], lwnfse_fonte_dados_fiscais_da_nota(array('nfsapijson' => json_encode($api))), "gravada, $nome");
        confere_igual($v[1], lwnfse_fonte_dados_fiscais_da_nota(array('nfsapijson' => json_encode(array('nota' => $api)))), "gravada com envelope, $nome");
    }
    confere_igual(array(), lwnfse_fonte_dados_fiscais_da_nota(array()), 'nota sem nfsapijson');
    confere_igual(array(), lwnfse_fonte_dados_fiscais_da_nota(array('nfsapijson' => 'não é json')), 'nfsapijson inválido');
}

function teste_fonte_no_webhook()
{
    $cfg = array_merge(fixture_cfg_base(), array('LWNFSE_TOKEN_WEBHOOK' => 'token-de-teste'));
    foreach (fonte_variantes() as $nome => $v) {
        $nota = array_merge(array('id' => '7c1e9a4b-2f3d-4e8a-b5c6-1d2e3f4a5b6c', 'idOperacao' => 'LW-NFS-101',
            'status' => 'autorizada', 'numeroNfse' => '1',
            'chaveAcesso' => '310620022ABCDEFGHIJKLMN0000000000123261100000K7QZ4'), $v[0]);
        $evento = array('eventoId' => '3f8b2c1a-6d4e-4b7f-9a21-0c5e8d7f6a10', 'tipo' => 'autorizada',
            'ocorridoEm' => '2026-12-01T10:00:00.000Z', 'nota' => $nota);
        dubles_limpar(array(array('nfsid' => '101', 'nfslwstatus' => 'processando',
            'nfsidoperacao' => 'LW-NFS-101', 'nfslwocorridoem' => null)));
        $r = aplicarWebhookNotaFiscalNacional(json_encode($evento), $cfg, 'token-de-teste');
        confere($r['ok'], "webhook, $nome: aplicado (" . $r['mensagem'] . ')');
        $sql = implode("\n", $GLOBALS['dubles_sql']);
        confere(strpos($sql, 'UPDATE notafiscal') !== false, "webhook, $nome: gravou a nota");
    }
}
