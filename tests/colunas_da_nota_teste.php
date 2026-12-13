<?php
// T3/T4/T6/T7/T8 — Campos da nota por coluna: cada coluna leva só o seu
// campo, com o tipo do contrato; precedências sobre a apiDetalhe; valores
// como lidos; validação local só do formato e das combinações do contrato;
// intermediário.

function colunas_cfg($cfgExtra = array())
{
    return array_merge(fixture_cfg_base(), fixture_cfg_chaves_novas_desligadas(), $cfgExtra);
}

function colunas_montar($colunas, $cfgExtra = array(), $nota = null)
{
    $nota = ($nota === null) ? fixture_nota_base() : $nota;
    return lwnfse_montar_nota(array_merge($nota, $colunas), colunas_cfg($cfgExtra));
}

function colunas_aceita($r, $rotulo)
{
    confere($r['ok'], "$rotulo: deveria ser aceita sem erro local, erros: " . json_encode($r['erros'], JSON_UNESCAPED_UNICODE));
}

function colunas_campos_com_erro($r)
{
    $campos = array();
    foreach ($r['erros'] as $erro) {
        $campos[] = $erro['campo'];
    }
    return $campos;
}

function colunas_erro_em($r, $campo, $rotulo)
{
    confere(!$r['ok'], "$rotulo: deveria recusar localmente");
    confere(in_array($campo, colunas_campos_com_erro($r), true),
        "$rotulo: erro esperado em $campo, obtidos: " . implode(', ', colunas_campos_com_erro($r)));
}

// O corpo é o de referência (sem coluna) mais $acrescimo, e só isso.
function colunas_so_acrescenta($r, $acrescimo, $rotulo, $cfgExtra = array(), $nota = null)
{
    colunas_aceita($r, $rotulo);
    $base = colunas_montar(array(), $cfgExtra, $nota);
    $esperado = array_replace_recursive($base['nota'], $acrescimo);
    confere_igual(lwnfse_json($esperado), lwnfse_json($r['nota']), "$rotulo: campos além dos esperados");
}

// ---------------------------------------------------------------------
// Um campo por coluna, com o tipo do contrato (AC1, AC2)
// ---------------------------------------------------------------------

function teste_colunas_cada_coluna_leva_so_o_seu_campo()
{
    $casos = array(
        array(array('nfstribissqn' => '4'), array('valores' => array('tribISSQN' => 4))),
        array(array('nfstpimunidade' => '5'), array('valores' => array('tpImunidade' => 5))),
        array(array('nfstpsusp' => '2', 'nfsnprocesso' => '123456789012345678901234567890'),
            array('valores' => array('exigSusp' => array('tpSusp' => 2, 'nProcesso' => '123456789012345678901234567890')))),
        array(array('nfspiscofinscst' => '99'), array('valores' => array('tribFed' => array('piscofins' => array('CST' => '99'))))),
        array(array('nfspiscofinscst' => '00', 'nfstpretpiscofins' => '0'),
            array('valores' => array('tribFed' => array('piscofins' => array('CST' => '00', 'tpRetPisCofins' => 0))))),
        array(array('nfsvretcp' => '1.00'), array('valores' => array('tribFed' => array('vRetCP' => '1.00')))),
        array(array('nfsvretirrf' => '2.50'), array('valores' => array('tribFed' => array('vRetIRRF' => '2.50')))),
        array(array('nfsvretcsll' => '0.00'), array('valores' => array('tribFed' => array('vRetCSLL' => '0.00')))),
        array(array('nfsibscbscindop' => '020101'), array('ibsCbs' => array('codigoIndicadorOperacao' => '020101'))),
        array(array('nfsibscbscst' => '000', 'nfsibscbscclasstrib' => '000001'),
            array('ibsCbs' => array('codigoSituacaoTributaria' => '000', 'codigoClassificacaoTributaria' => '000001'))),
        array(array('nfsibscbsenviar' => 'sim'), array('ibsCbs' => array('enviar' => true))),
        array(array('nfsregaptribsn' => '3'), array('emitente' => array('regApTribSN' => 3))),
        array(array('nfsemitim' => '0012345'), array('emitente' => array('enviarInscricaoMunicipal' => true, 'inscricaoMunicipal' => '0012345'))),
    );
    foreach ($casos as $i => $caso) {
        colunas_so_acrescenta(colunas_montar($caso[0]), $caso[1], 'caso ' . $i . ' ' . implode(',', array_keys($caso[0])));
    }
}

function teste_colunas_ordem_das_chaves_do_contrato_em_valores()
{
    $r = colunas_montar(array('nfstribissqn' => '1', 'nfstpimunidade' => '1', 'nfstpsusp' => '1',
        'nfsnprocesso' => '123456789012345678901234567890', 'nfstpretissqn' => '1',
        'nfstottribformato' => 'pTotTribSN', 'nfsptottribsn' => '6.00', 'nfsvretcp' => '1.00'));
    colunas_aceita($r, 'ordem');
    confere_igual(array('valorServico', 'tribISSQN', 'tpImunidade', 'exigSusp', 'tpRetISSQN', 'totTrib', 'tribFed'),
        array_keys($r['nota']['valores']), 'ordem das chaves de valores');
    $r = colunas_montar(array('nfsvretcsll' => '1.00', 'nfspaliqpis' => '1.00', 'nfspiscofinscst' => '01', 'nfsvretcp' => '2.00'));
    confere_igual(array('piscofins', 'vRetCP', 'vRetCSLL'), array_keys($r['nota']['valores']['tribFed']), 'ordem de tribFed');
    confere_igual(array('CST', 'pAliqPis'), array_keys($r['nota']['valores']['tribFed']['piscofins']), 'ordem de piscofins');
}

// ---------------------------------------------------------------------
// Precedências (AC2)
// ---------------------------------------------------------------------

function teste_colunas_reg_ap_trib_sn()
{
    foreach (array('1', '2', '3') as $regime) {
        // Vai mesmo com a chave desligada.
        colunas_so_acrescenta(colunas_montar(array('nfsregaptribsn' => $regime)),
            array('emitente' => array('regApTribSN' => (int) $regime)), "coluna $regime, chave desligada");
        // Prevalece sobre a chave ligada.
        $cfg = array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '1');
        $r = colunas_montar(array('nfsregaptribsn' => $regime), $cfg);
        confere_igual((int) $regime, $r['nota']['emitente']['regApTribSN'], "coluna $regime sobre a chave 1");
    }
    // 0 desliga na nota, sem erro de configuração.
    $r = colunas_montar(array('nfsregaptribsn' => '0'), array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '2'));
    colunas_aceita($r, 'coluna 0');
    confere(!isset($r['nota']['emitente']), '0 desliga o campo ligado pela apiDetalhe');
    $r = colunas_montar(array('nfsregaptribsn' => '0'), array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '4'));
    colunas_aceita($r, 'coluna 0 com chave inválida');
    // NULL e '' = configuração.
    foreach (array(null, '') as $vazio) {
        $r = colunas_montar(array('nfsregaptribsn' => $vazio), array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '2'));
        confere_igual(2, $r['nota']['emitente']['regApTribSN'], 'coluna vazia vale a apiDetalhe');
    }
    foreach (array('4', '1.0', ' 1', '01') as $invalido) {
        colunas_erro_em(colunas_montar(array('nfsregaptribsn' => $invalido)), 'emitente.regApTribSN', "regime $invalido");
    }
}

function teste_colunas_reg_ap_trib_sn_nao_muda_a_aliquota_simples()
{
    $casos = fixture_casos();
    list($nota, $cfg) = $casos['iss_retido_simples'];
    // Configuração 1 (apura pelo Simples) com coluna 2: a alíquota segue a configuração.
    $r = lwnfse_montar_nota(array_merge($nota, array('nfsregaptribsn' => '2')), array_merge($cfg, fixture_cfg_chaves_novas_desligadas()));
    colunas_aceita($r, 'retido no Simples com coluna 2');
    confere_igual(3.5, $r['nota']['valores']['aliquotaSimples'], 'aliquotaSimples continua pela configuração');
    confere_igual(2, $r['nota']['emitente']['regApTribSN'], 'regApTribSN da coluna');
    // Configuração 0 com coluna 1: a alíquota não passa a ir.
    $cfg['LWNFSE_REG_AP_TRIB_SN'] = '0';
    $r = lwnfse_montar_nota(array_merge($nota, array('nfsregaptribsn' => '1')), array_merge($cfg, fixture_cfg_chaves_novas_desligadas()));
    confere(!isset($r['nota']['valores']['aliquotaSimples']), 'coluna não liga a aliquotaSimples');
}

function teste_colunas_inscricao_municipal()
{
    // nfsenviarim sim: envia true e a IM da apiDetalhe, se houver.
    colunas_so_acrescenta(colunas_montar(array('nfsenviarim' => 'sim')),
        array('emitente' => array('enviarInscricaoMunicipal' => true)), 'sim sem IM');
    $r = colunas_montar(array('nfsenviarim' => 'sim'), array('LWNFSE_INSCRICAO_MUNICIPAL' => '7654321'));
    confere_igual(array('enviarInscricaoMunicipal' => true, 'inscricaoMunicipal' => '7654321'), $r['nota']['emitente'], 'sim com IM da apiDetalhe');
    // nfsemitim sozinha: envio true, mesmo com a chave em nao.
    $r = colunas_montar(array('nfsemitim' => 'IM-12.345'), array('LWNFSE_ENVIAR_IM' => 'nao'));
    confere_igual(array('enviarInscricaoMunicipal' => true, 'inscricaoMunicipal' => 'IM-12.345'), $r['nota']['emitente'],
        'IM da nota como lida, com envio true');
    // nao desliga, e a IM da apiDetalhe não vai.
    $r = colunas_montar(array('nfsenviarim' => 'nao'), array('LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '7654321'));
    colunas_aceita($r, 'nao');
    confere_igual(array('enviarInscricaoMunicipal' => false), $r['nota']['emitente'], 'nao envia false sem IM');
    // sim + IM da nota prevalece sobre a da apiDetalhe.
    $r = colunas_montar(array('nfsenviarim' => 'sim', 'nfsemitim' => '111'), array('LWNFSE_INSCRICAO_MUNICIPAL' => '7654321'));
    confere_igual('111', $r['nota']['emitente']['inscricaoMunicipal'], 'IM da nota prevalece');
    // Ordem das chaves de emitente.
    $r = colunas_montar(array('nfsemitim' => '111', 'nfsregaptribsn' => '1'));
    confere_igual(array('regApTribSN', 'enviarInscricaoMunicipal', 'inscricaoMunicipal'), array_keys($r['nota']['emitente']), 'ordem de emitente');
    // Erro de configuração da apiDetalhe deixa de valer quando a coluna decide.
    colunas_aceita(colunas_montar(array('nfsenviarim' => 'nao'), array('LWNFSE_ENVIAR_IM' => 'talvez')), 'coluna sobre chave inválida');
}

function teste_colunas_tot_trib_por_nota()
{
    $apiPtotTrib = array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTrib', 'LWNFSE_P_TOT_TRIB_FED' => '10.00',
        'LWNFSE_P_TOT_TRIB_EST' => '0', 'LWNFSE_P_TOT_TRIB_MUN' => '2.00');
    // Formato da nota prevalece e os valores vêm só das colunas.
    $r = colunas_montar(array('nfstottribformato' => 'pTotTribSN', 'nfsptottribsn' => '6.00', 'nfsptottribfed' => '99.00'), $apiPtotTrib);
    colunas_aceita($r, 'pTotTribSN da nota');
    confere_igual(array('pTotTribSN' => '6.00'), $r['nota']['valores']['totTrib'], 'um só formato, da nota');
    $r = colunas_montar(array('nfstottribformato' => 'pTotTrib', 'nfsptottribfed' => '1.00', 'nfsptottribest' => '0.00',
        'nfsptottribmun' => '150.00'));
    colunas_aceita($r, 'pTotTrib da nota, sem teto de 100');
    confere_igual(array('pTotTrib' => array('pTotTribFed' => '1.00', 'pTotTribEst' => '0.00', 'pTotTribMun' => '150.00')),
        $r['nota']['valores']['totTrib'], 'pTotTrib da nota');
    // vTotTrib pelas colunas fixas da nota, não pelas de LWNFSE_COLUNAS_V_TOT_TRIB.
    $nota = fixture_nota_base();
    $nota['valorfed'] = '1.00';
    $r = colunas_montar(array('nfstottribformato' => 'vTotTrib'), array('LWNFSE_COLUNAS_V_TOT_TRIB' => 'valorfed,valorfed,valorfed'), $nota);
    colunas_aceita($r, 'vTotTrib da nota');
    confere_igual(array('vTotTrib' => array('vTotTribFed' => '12.34', 'vTotTribEst' => '0', 'vTotTribMun' => '45.60')),
        $r['nota']['valores']['totTrib'], 'vTotTrib das colunas fixas');
    // nenhum: sem totTrib, mesmo com a chave ligada (e com a chave inválida).
    $r = colunas_montar(array('nfstottribformato' => 'nenhum'), $apiPtotTrib);
    colunas_aceita($r, 'nenhum');
    confere(!isset($r['nota']['valores']['totTrib']), 'nenhum omite o totTrib');
    colunas_aceita(colunas_montar(array('nfstottribformato' => 'nenhum'), array('LWNFSE_TOT_TRIB_FORMATO' => 'ambos')), 'nenhum sobre chave inválida');
    // Coluna exigida ausente ou vazia: erro com o campo.
    colunas_erro_em(colunas_montar(array('nfstottribformato' => 'pTotTribSN')), 'valores.totTrib.pTotTribSN', 'sem nfsptottribsn');
    colunas_erro_em(colunas_montar(array('nfstottribformato' => 'pTotTrib', 'nfsptottribfed' => '1.00', 'nfsptottribest' => '1.00',
        'nfsptottribmun' => '')), 'valores.totTrib.pTotTrib.pTotTribMun', 'pTotTrib sem esfera');
    $semMun = fixture_nota_base();
    unset($semMun['nfsvtottribmun']);
    colunas_erro_em(colunas_montar(array('nfstottribformato' => 'vTotTrib'), array(), $semMun), 'valores.totTrib.vTotTrib.vTotTribMun', 'vTotTrib sem esfera');
    // Formato não se deduz das colunas preenchidas.
    $r = colunas_montar(array('nfsptottribsn' => '6.00'));
    confere(!isset($r['nota']['valores']['totTrib']), 'coluna de valor sem o formato não liga nada');
    foreach (array('ptottribsn', 'PTOTTRIBSN', 'ambos', '0', ' pTotTrib') as $invalido) {
        colunas_erro_em(colunas_montar(array('nfstottribformato' => $invalido)), 'valores.totTrib', "formato $invalido");
    }
}

function teste_colunas_tp_ret_issqn_omite_iss_retido()
{
    foreach (array('1', '2', '3') as $tipo) {
        $r = colunas_montar(array('nfstpretissqn' => $tipo));
        colunas_aceita($r, "tpRetISSQN $tipo sem retenção");
        confere(!array_key_exists('issRetido', $r['nota']['valores']), "tpRetISSQN $tipo omite issRetido");
        confere_igual((int) $tipo, $r['nota']['valores']['tpRetISSQN'], 'tpRetISSQN como número');
    }
    // Retenção da nota com tpRetISSQN 2: aceita, sem issRetido.
    $r = colunas_montar(array('nfstpretissqn' => '2', 'nfsiss_retido' => '1'));
    colunas_aceita($r, 'retido com 2');
    confere(!array_key_exists('issRetido', $r['nota']['valores']), 'issRetido omitido');
    // Divergência: retenção com 1 ou 3.
    foreach (array('1', '3') as $tipo) {
        colunas_erro_em(colunas_montar(array('nfstpretissqn' => $tipo, 'nfsiss_retido' => '1')), 'valores.tpRetISSQN', "retido com $tipo");
    }
    // Sem a coluna, issRetido vai como sempre.
    $r = colunas_montar(array('nfstpretissqn' => null));
    confere_igual(false, $r['nota']['valores']['issRetido'], 'sem coluna, issRetido como antes');
}

function teste_colunas_ibscbs()
{
    $r = colunas_montar(array('nfsibscbsenviar' => 'nao'), array('LWNFSE_IBSCBS_ENVIAR' => 'sim'));
    confere_igual(array('enviar' => false), $r['nota']['ibsCbs'], 'nao desliga o envio ligado pela apiDetalhe');
    $r = colunas_montar(array('nfsibscbscst' => '000', 'nfsibscbscclasstrib' => '000001'), array('LWNFSE_IBSCBS_ENVIAR' => 'sim'));
    confere_igual(array('enviar' => true, 'codigoSituacaoTributaria' => '000', 'codigoClassificacaoTributaria' => '000001'),
        $r['nota']['ibsCbs'], 'envio da apiDetalhe com códigos da nota');
    $r = colunas_montar(array('nfsibscbscindop' => '020101'));
    confere_igual(array('codigoIndicadorOperacao' => '020101'), $r['nota']['ibsCbs'], 'só o código, sem envio configurado');
    colunas_aceita(colunas_montar(array('nfsibscbsenviar' => 'sim'), array('LWNFSE_IBSCBS_ENVIAR' => '2')), 'coluna sobre chave inválida');
}

function teste_colunas_liga_desliga_recusa_0_e_1()
{
    foreach (array('nfsenviarim' => 'emitente.enviarInscricaoMunicipal', 'nfsibscbsenviar' => 'ibsCbs.enviar') as $coluna => $campo) {
        foreach (array('0', '1', 'Sim', 'SIM', 'não', 'true', 's', ' sim') as $invalido) {
            colunas_erro_em(colunas_montar(array($coluna => $invalido)), $campo, "$coluna = $invalido");
        }
    }
}

function teste_colunas_coluna_prevalece_so_naquela_nota()
{
    $cfg = colunas_cfg(array('LWNFSE_IBSCBS_ENVIAR' => 'sim'));
    $casos = fixture_casos();
    $comColuna = array_merge($casos['cnpj_com_endereco'][0], array('nfsibscbsenviar' => 'nao'));
    $semColuna = $casos['cpf_sem_endereco_com_informacoes'][0];
    $primeira = lwnfse_montar_nota($comColuna, $cfg);
    $segunda = lwnfse_montar_nota($semColuna, $cfg);
    confere_igual(false, $primeira['nota']['ibsCbs']['enviar'], 'nota com coluna');
    confere_igual(true, $segunda['nota']['ibsCbs']['enviar'], 'nota seguinte volta à apiDetalhe');
}

// ---------------------------------------------------------------------
// Valores como informados (AC4)
// ---------------------------------------------------------------------

function teste_colunas_valores_como_lidos()
{
    $r = colunas_montar(array('nfsvretirrf' => '1000.00', 'nfsvretcp' => '0.00', 'nfsvretcsll' => '0',
        'nfspiscofinscst' => '01', 'nfspaliqpis' => '0.65', 'nfspaliqcofins' => '99.99', 'nfsvbcpiscofins' => '999999999999999.99'));
    colunas_aceita($r, 'valores no limite');
    $tribFed = $r['nota']['valores']['tribFed'];
    confere_igual('1000.00', $tribFed['vRetIRRF'], 'sem tirar zeros');
    confere_igual('0', $tribFed['vRetCSLL'], 'sem completar casas');
    confere_igual('999999999999999.99', $tribFed['piscofins']['vBCPisCofins'], '15 dígitos inteiros');
    // trim do decimal lido (só espaço em volta).
    $r = colunas_montar(array('nfsvretcp' => ' 12.30 '));
    confere_igual('12.30', $r['nota']['valores']['tribFed']['vRetCP'], 'decimal com espaço em volta');
    // Fora do formato: recusa, nunca converte nem arredonda.
    foreach (array('1,50', '1e3', '1E3', '-1.00', '+1.00', '06.50', '1.505', '.50', '1.', 'abc', '0x10', '1 000.00',
        '1000000000000000.00') as $invalido) {
        colunas_erro_em(colunas_montar(array('nfsvretcp' => $invalido)), 'valores.tribFed.vRetCP', "decimal $invalido");
    }
    foreach (array('100.00', '1.234') as $invalido) {
        colunas_erro_em(colunas_montar(array('nfspiscofinscst' => '01', 'nfspaliqpis' => $invalido)),
            'valores.tribFed.piscofins.pAliqPis', "alíquota $invalido");
    }
    colunas_erro_em(colunas_montar(array('nfstottribformato' => 'pTotTribSN', 'nfsptottribsn' => '1000.00')),
        'valores.totTrib.pTotTribSN', 'percentual com 4 dígitos');
    // Enumeração: "2a" não vira 2; fora da lista recusa.
    foreach (array('2a', '3', '0', '', ' 1', '1.0', '01') as $invalido) {
        if ($invalido === '') {
            continue; // vazio = não informada
        }
        colunas_erro_em(colunas_montar(array('nfstribissqn' => $invalido)), 'valores.tribISSQN', "tribISSQN $invalido");
    }
    colunas_erro_em(colunas_montar(array('nfstpimunidade' => '6')), 'valores.tpImunidade', 'tpImunidade 6');
    colunas_erro_em(colunas_montar(array('nfspiscofinscst' => '01', 'nfstpretpiscofins' => '10')),
        'valores.tribFed.piscofins.tpRetPisCofins', 'tpRetPisCofins 10');
    // Códigos: exatamente como lidos, sem tirar pontuação nem completar zeros.
    foreach (array('02.01.01', '20101', ' 020101', '0201010') as $invalido) {
        colunas_erro_em(colunas_montar(array('nfsibscbscindop' => $invalido)), 'ibsCbs.codigoIndicadorOperacao', "cIndOp $invalido");
    }
    foreach (array('1', '10', '001') as $invalido) {
        colunas_erro_em(colunas_montar(array('nfspiscofinscst' => $invalido)), 'valores.tribFed.piscofins.CST', "CST $invalido");
    }
    colunas_erro_em(colunas_montar(array('nfstpsusp' => '1', 'nfsnprocesso' => '12345')), 'valores.exigSusp.nProcesso', 'nProcesso curto');
    colunas_erro_em(colunas_montar(array('nfsemitim' => '1234567890123456')), 'emitente.inscricaoMunicipal', 'IM com 16');
    colunas_erro_em(colunas_montar(array('nfsemitim' => '   ')), 'emitente.inscricaoMunicipal', 'IM só espaços');
}

function teste_colunas_biblioteca_sem_conversao_de_valor()
{
    // Na seção dos campos por coluna não há float, round, number_format
    // nem sprintf: o valor vai como lido.
    $biblioteca = ler_do_kit('biblioteca/lwNFSE_core.php');
    $inicio = strpos($biblioteca, '// 6.2 CAMPOS DA NOTA POR COLUNA');
    $fim = strpos($biblioteca, '// 7. GRAVAÇÃO');
    confere($inicio !== false && $fim !== false && $fim > $inicio, 'seção 6.2 da biblioteca não encontrada');
    $secao = substr($biblioteca, $inicio, $fim - $inicio);
    $codigo = preg_replace('#^\s*//.*$#m', '', $secao);
    foreach (array('(float)', 'floatval', 'round(', 'number_format', 'sprintf', 'floor(', 'ceil(', 'bcadd', 'array_sum') as $proibido) {
        confere(stripos($codigo, $proibido) === false, "seção 6.2 usa $proibido");
    }
}

// ---------------------------------------------------------------------
// Validação local: lista fechada (AC4)
// ---------------------------------------------------------------------

function teste_colunas_fica_combinacoes_do_contrato()
{
    // exigSusp com tpSusp e nProcesso juntos.
    colunas_erro_em(colunas_montar(array('nfstpsusp' => '1')), 'valores.exigSusp.nProcesso', 'só tpSusp');
    colunas_erro_em(colunas_montar(array('nfsnprocesso' => '123456789012345678901234567890')), 'valores.exigSusp.tpSusp', 'só nProcesso');
    // issRetido x tpRetISSQN.
    colunas_erro_em(colunas_montar(array('nfstpretissqn' => '1', 'nfsiss_retido' => '1')), 'valores.tpRetISSQN', 'divergente');
    // Endereço do intermediário tudo ou nada.
    $itm = fixture_intermediario();
    $itm['itmbairro'] = null;
    colunas_erro_em(colunas_montar($itm), 'intermediario.endereco', 'endereço do intermediário incompleto');
    $itm = fixture_intermediario();
    $itm['itmcep'] = '3200';
    colunas_erro_em(colunas_montar($itm), 'intermediario.endereco.cep', 'CEP do intermediário');
    // totTrib: formato válido e três esferas (acima, em teste_colunas_tot_trib_por_nota).
    colunas_erro_em(colunas_montar(array('nfstottribformato' => 'pTotTrib', 'nfsptottribfed' => '1.00')),
        'valores.totTrib.pTotTrib.pTotTribEst', 'pTotTrib incompleto');
    // piscofins exige o CST.
    colunas_erro_em(colunas_montar(array('nfsvpis' => '1.00')), 'valores.tribFed.piscofins.CST', 'piscofins sem CST');
    colunas_erro_em(colunas_montar(array('nfstpretpiscofins' => '0')), 'valores.tribFed.piscofins.CST', 'tpRetPisCofins sem CST');
    // CST e cClassTrib do IBS/CBS juntos.
    colunas_erro_em(colunas_montar(array('nfsibscbscst' => '000')), 'ibsCbs.codigoClassificacaoTributaria', 'CST sem cClassTrib');
    colunas_erro_em(colunas_montar(array('nfsibscbscclasstrib' => '000001')), 'ibsCbs.codigoSituacaoTributaria', 'cClassTrib sem CST');
    // ibsCbs.enviar = false com código (da coluna ou da apiDetalhe).
    colunas_erro_em(colunas_montar(array('nfsibscbsenviar' => 'nao', 'nfsibscbscindop' => '020101')), 'ibsCbs.enviar', 'nao com código');
    colunas_erro_em(colunas_montar(array('nfsibscbscindop' => '020101'), array('LWNFSE_IBSCBS_ENVIAR' => 'nao')),
        'ibsCbs.enviar', 'nao da apiDetalhe com código');
    // enviarInscricaoMunicipal = false com IM.
    colunas_erro_em(colunas_montar(array('nfsenviarim' => 'nao', 'nfsemitim' => '111')), 'emitente.enviarInscricaoMunicipal', 'nao com IM');
}

// Regras que a API e a Sefin decidem: a nota sai do kit sem erro local.
function teste_colunas_sai_nao_viram_regra_local()
{
    $semEndereco = fixture_casos();
    $semEndereco = $semEndereco['cpf_sem_endereco_com_informacoes'][0];
    $itmCnpjSemEndereco = array('nfs_itmpesid' => '1', 'itmid' => '1', 'itmnome' => 'CLIENTE EXEMPLO LTDA',
        'itmcpfcnpj' => '11.222.333/0001-81');
    $casos = array(
        'E0585 exigSusp com tribISSQN 2' => array(array('nfstribissqn' => '2', 'nfstpsusp' => '1',
            'nfsnprocesso' => '123456789012345678901234567890'), null),
        'E0592 tpImunidade sem tribISSQN 2' => array(array('nfstribissqn' => '1', 'nfstpimunidade' => '3'), null),
        'E0592 tribISSQN 2 sem tpImunidade' => array(array('nfstribissqn' => '2'), null),
        'E0592 tpImunidade sem tribISSQN' => array(array('nfstpimunidade' => '1'), null),
        'E0580 imunidade com retenção' => array(array('nfstribissqn' => '2', 'nfstpimunidade' => '1', 'nfstpretissqn' => '2',
            'nfsiss_retido' => '1'), null),
        'E0237 tpRetISSQN 2 sem endereço do tomador' => array(array('nfstpretissqn' => '2'), $semEndereco),
        'E0237 tpRetISSQN 3 sem endereço do tomador' => array(array('nfstpretissqn' => '3'), $semEndereco),
        'E0293 tpRetISSQN 3 sem intermediário' => array(array('nfstpretissqn' => '3'), null),
        'E1388 intermediário CNPJ sem endereço' => array($itmCnpjSemEndereco, null),
        'alíquota sem base de cálculo' => array(array('nfspiscofinscst' => '01', 'nfspaliqpis' => '0.65'), null),
        'alíquota sem valor do PIS e da COFINS' => array(array('nfspiscofinscst' => '01', 'nfspaliqcofins' => '3.00',
            'nfsvbcpiscofins' => '1500.00'), null),
        'E0720 tpRetPisCofins sem vRetCSLL' => array(array('nfspiscofinscst' => '01', 'nfstpretpiscofins' => '3'), null),
        'E0724 vRetCSLL sem tpRetPisCofins' => array(array('nfsvretcsll' => '15.00'), null),
        'pTotTrib acima de 100' => array(array('nfstottribformato' => 'pTotTrib', 'nfsptottribfed' => '150.00',
            'nfsptottribest' => '0', 'nfsptottribmun' => '999.99'), null),
        'pTotTribSN acima de 100' => array(array('nfstottribformato' => 'pTotTribSN', 'nfsptottribsn' => '120.00'), null),
        'imunidade com regApTribSN (perfil do prestador)' => array(array('nfstribissqn' => '2', 'nfstpimunidade' => '1',
            'nfsregaptribsn' => '1'), null),
        'vRetIRRF acima do valor do serviço' => array(array('nfsvretirrf' => '999999.00'), null),
        'intermediário com dígito verificador inválido' => array(array('nfs_itmpesid' => '9', 'itmid' => '9', 'itmnome' => 'X',
            'itmcpfcnpj' => '11222333000100'), null),
        'ibsCbs enviar false sem código' => array(array('nfsibscbsenviar' => 'nao'), null),
    );
    foreach ($casos as $rotulo => $caso) {
        colunas_aceita(colunas_montar($caso[0], array(), $caso[1]), $rotulo);
    }
}

// ---------------------------------------------------------------------
// Intermediário (AC1, AC4)
// ---------------------------------------------------------------------

function teste_colunas_intermediario()
{
    $r = colunas_montar(fixture_intermediario());
    colunas_aceita($r, 'intermediário completo');
    confere_igual(array('documento' => '12345678909', 'nome' => 'PESSOA FISICA EXEMPLO', 'email' => 'pessoa@example.com',
        'telefone' => '3100000001', 'endereco' => array('cep' => '32000000', 'logradouro' => 'Rua Exemplo', 'numero' => '42',
        'bairro' => 'Centro', 'codigoMunicipio' => '3118601', 'complemento' => 'Sala 2')),
        $r['nota']['intermediario'], 'intermediário normalizado como o tomador');
    $chaves = array_keys($r['nota']);
    confere_igual('intermediario', end($chaves), 'intermediario por último');
    // Presença por itmid.
    $semId = fixture_intermediario();
    $semId['itmid'] = null;
    $r = colunas_montar($semId);
    colunas_aceita($r, 'sem itmid');
    confere(!isset($r['nota']['intermediario']), 'sem itmid não há intermediário');
    // View sem os alias: nada muda.
    $base = colunas_montar(array());
    confere(!isset($base['nota']['intermediario']), 'view sem alias');
    // Sem endereço: só documento e nome; CNPJ alfanumérico aceito sem DV.
    $r = colunas_montar(array('itmid' => '5', 'itmnome' => 'EMPRESA', 'itmcpfcnpj' => '12.abc.345/01de-35'));
    colunas_aceita($r, 'CNPJ alfanumérico');
    confere_igual(array('documento' => '12ABC34501DE35', 'nome' => 'EMPRESA'), $r['nota']['intermediario'], 'sem endereço');
    // Formato e nome.
    colunas_erro_em(colunas_montar(array('itmid' => '5', 'itmnome' => 'X', 'itmcpfcnpj' => '123')), 'intermediario.documento', 'documento curto');
    colunas_erro_em(colunas_montar(array('itmid' => '5', 'itmnome' => 'X', 'itmcpfcnpj' => null)), 'intermediario.documento', 'sem documento');
    colunas_erro_em(colunas_montar(array('itmid' => '5', 'itmnome' => '', 'itmcpfcnpj' => '12345678909')), 'intermediario.nome', 'sem nome');
}

function teste_colunas_intermediario_nao_muda_erros_do_tomador()
{
    foreach (fixture_casos() as $nome => $caso) {
        $sem = lwnfse_montar_nota($caso[0], colunas_cfg());
        $itm = fixture_intermediario();
        $itm['itmcpfcnpj'] = 'X';
        $com = lwnfse_montar_nota(array_merge($caso[0], $itm), colunas_cfg());
        $doTomador = array();
        foreach ($com['erros'] as $erro) {
            if (strpos($erro['campo'], 'intermediario') !== 0) {
                $doTomador[] = $erro;
            }
        }
        confere_igual($sem['erros'], $doTomador, "$nome: erros fora do intermediário inalterados");
        confere(in_array('intermediario.documento', colunas_campos_com_erro($com), true), "$nome: erro do intermediário");
        $antes = $sem['nota'];
        $depois = $com['nota'];
        unset($depois['intermediario']);
        confere_igual(lwnfse_json($antes), lwnfse_json($depois), "$nome: corpo do tomador inalterado");
    }
}
