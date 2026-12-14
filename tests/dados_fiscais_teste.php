<?php
// T3 — Cada chave ligada acrescenta só o campo certo; um formato de totTrib
// por nota; nenhum valor calculado, somado, convertido ou arredondado.

function fiscais_montar($cfgExtra, $nota = null)
{
    $nota = ($nota === null) ? fixture_nota_base() : $nota;
    $cfg = array_merge(fixture_cfg_base(), fixture_cfg_chaves_novas_desligadas(), $cfgExtra);
    return lwnfse_montar_nota($nota, $cfg);
}

// A requisição com a chave ligada é a de referência mais as $chaves dadas.
function fiscais_so_acrescenta($r, $esperadoExtra)
{
    $base = fiscais_montar(array());
    confere($r['ok'], 'nota com chave ligada deveria ser válida: ' . json_encode($r['erros'], JSON_UNESCAPED_UNICODE));
    $esperado = array_replace_recursive($base['nota'], $esperadoExtra);
    confere_igual(lwnfse_json($esperado), lwnfse_json($r['nota']), 'campos além dos esperados');
}

function fiscais_erro_em($r, $campo)
{
    confere(!$r['ok'], 'deveria recusar localmente');
    $campos = array();
    foreach ($r['erros'] as $e) {
        $campos[] = $e['campo'];
    }
    confere(in_array($campo, $campos, true), 'erro esperado em ' . $campo . ', obtidos: ' . implode(', ', $campos));
}

function teste_fiscais_reg_ap_trib_sn()
{
    foreach (array('1', '2', '3') as $regime) {
        $r = fiscais_montar(array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => $regime));
        fiscais_so_acrescenta($r, array('emitente' => array('regApTribSN' => (int) $regime)));
    }
    foreach (array('0', '', '4', 'x') as $regime) {
        $r = fiscais_montar(array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => $regime));
        fiscais_erro_em($r, 'emitente.regApTribSN');
    }
}

function teste_fiscais_inscricao_municipal()
{
    $r = fiscais_montar(array('LWNFSE_ENVIAR_IM' => 'sim'));
    fiscais_so_acrescenta($r, array('emitente' => array('enviarInscricaoMunicipal' => true)));

    $r = fiscais_montar(array('LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345'));
    fiscais_so_acrescenta($r, array('emitente' => array('enviarInscricaoMunicipal' => true, 'inscricaoMunicipal' => '0012345')));

    // false nunca vai com a IM, mesmo configurada (a API recusa a combinação).
    $r = fiscais_montar(array('LWNFSE_ENVIAR_IM' => 'nao', 'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345'));
    fiscais_so_acrescenta($r, array('emitente' => array('enviarInscricaoMunicipal' => false)));
    confere(!isset($r['nota']['emitente']['inscricaoMunicipal']), 'false não pode ir com a IM');

    // IM sem o envio ligado não vai.
    $r = fiscais_montar(array('LWNFSE_INSCRICAO_MUNICIPAL' => '0012345'));
    confere(!isset($r['nota']['emitente']), 'IM sem LWNFSE_ENVIAR_IM não pode ir');

    fiscais_erro_em(fiscais_montar(array('LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '1234567890123456')),
        'emitente.inscricaoMunicipal');
    fiscais_erro_em(fiscais_montar(array('LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '   ')),
        'emitente.inscricaoMunicipal');
    fiscais_erro_em(fiscais_montar(array('LWNFSE_ENVIAR_IM' => 'talvez')), 'emitente.enviarInscricaoMunicipal');
}

function teste_fiscais_ibscbs_enviar()
{
    fiscais_so_acrescenta(fiscais_montar(array('LWNFSE_IBSCBS_ENVIAR' => 'sim')), array('ibsCbs' => array('enviar' => true)));
    fiscais_so_acrescenta(fiscais_montar(array('LWNFSE_IBSCBS_ENVIAR' => 'nao')), array('ibsCbs' => array('enviar' => false)));
    fiscais_erro_em(fiscais_montar(array('LWNFSE_IBSCBS_ENVIAR' => '2')), 'ibsCbs.enviar');
}

function teste_fiscais_tot_trib_um_formato_sem_calculo()
{
    $r = fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN', 'LWNFSE_P_TOT_TRIB_SN' => '6.5'));
    fiscais_so_acrescenta($r, array('valores' => array('totTrib' => array('pTotTribSN' => '6.5'))));

    $r = fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTrib', 'LWNFSE_P_TOT_TRIB_FED' => '13.45',
        'LWNFSE_P_TOT_TRIB_EST' => '0', 'LWNFSE_P_TOT_TRIB_MUN' => '100.00',
        'LWNFSE_P_TOT_TRIB_SN' => '6.00'));
    fiscais_so_acrescenta($r, array('valores' => array('totTrib' => array('pTotTrib' =>
        array('pTotTribFed' => '13.45', 'pTotTribEst' => '0', 'pTotTribMun' => '100.00')))));
    confere_igual(array('pTotTrib'), array_keys($r['nota']['valores']['totTrib']), 'um só formato');

    // vTotTrib: lido das colunas da nota, exatamente como está.
    $r = fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'vTotTrib',
        'LWNFSE_COLUNAS_V_TOT_TRIB' => 'nfsvtottribfed, nfsvtottribest, nfsvtottribmun'));
    fiscais_so_acrescenta($r, array('valores' => array('totTrib' => array('vTotTrib' =>
        array('vTotTribFed' => '12.34', 'vTotTribEst' => '0', 'vTotTribMun' => '45.60')))));

    // Nada de conversão nem arredondamento: fora do formato, recusa local.
    foreach (array('6,50', '06.50', '6.505', '1000.00', '-1', ' ') as $invalido) {
        fiscais_erro_em(fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN', 'LWNFSE_P_TOT_TRIB_SN' => $invalido)),
            'valores.totTrib.pTotTribSN');
    }
    fiscais_erro_em(fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTrib', 'LWNFSE_P_TOT_TRIB_FED' => '1',
        'LWNFSE_P_TOT_TRIB_EST' => '2')), 'valores.totTrib.pTotTrib.pTotTribMun');
    $nota = fixture_nota_base();
    $nota['nfsvtottribmun'] = '45.6';
    $nota['nfsvtottribest'] = '1.999';
    fiscais_erro_em(fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'vTotTrib',
        'LWNFSE_COLUNAS_V_TOT_TRIB' => 'nfsvtottribfed,nfsvtottribest,nfsvtottribmun'), $nota),
        'valores.totTrib.vTotTrib.vTotTribEst');
    fiscais_erro_em(fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'vTotTrib',
        'LWNFSE_COLUNAS_V_TOT_TRIB' => 'nfsvtottribfed,nfsvtottribest')), 'valores.totTrib.vTotTrib');
    fiscais_erro_em(fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'vTotTrib',
        'LWNFSE_COLUNAS_V_TOT_TRIB' => 'nfsvtottribfed,nfsvtottribest,coluna_inexistente')),
        'valores.totTrib.vTotTrib.vTotTribMun');
    fiscais_erro_em(fiscais_montar(array('LWNFSE_TOT_TRIB_FORMATO' => 'ambos')), 'valores.totTrib');
}

function teste_fiscais_chaves_desligadas_por_zero_ou_vazio()
{
    foreach (array('0', '') as $desligada) {
        $r = fiscais_montar(array('LWNFSE_ENVIAR_IM' => $desligada, 'LWNFSE_IBSCBS_ENVIAR' => $desligada,
            'LWNFSE_ENVIAR_REG_AP_TRIB_SN' => $desligada, 'LWNFSE_REG_AP_TRIB_SN' => '1',
            'LWNFSE_TOT_TRIB_FORMATO' => $desligada,
            'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345', 'LWNFSE_P_TOT_TRIB_SN' => '6.00'));
        fiscais_so_acrescenta($r, array());
    }
}

function teste_fiscais_todas_ligadas_juntas()
{
    $r = fiscais_montar(array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '2',
        'LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345',
        'LWNFSE_IBSCBS_ENVIAR' => 'sim', 'LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN',
        'LWNFSE_P_TOT_TRIB_SN' => '0'));
    fiscais_so_acrescenta($r, array(
        'emitente' => array('regApTribSN' => 2, 'enviarInscricaoMunicipal' => true, 'inscricaoMunicipal' => '0012345'),
        'valores' => array('totTrib' => array('pTotTribSN' => '0')),
        'ibsCbs' => array('enviar' => true),
    ));
}
