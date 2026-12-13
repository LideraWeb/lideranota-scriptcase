<?php
// Notas de fixture para o teste de regressão da requisição.
//
// Cada caso é uma linha da notafiscal_vw (dados FICTÍCIOS) e uma
// configuração. requisicoes-antes.json guarda o que a biblioteca ANTERIOR
// ao kit 1.0.0 montava para cada caso: com as chaves novas desligadas, a
// biblioteca do kit tem de montar exatamente o mesmo.
//
// requisicoes-1.0.0.json guarda o que a biblioteca do kit 1.0.0 montava
// para cada caso combinado com cada configuração de
// fixture_combinacoes_cfg(): sem as colunas novas da 1.1.0, a biblioteca
// atual tem de montar exatamente o mesmo.

function fixture_cfg_base()
{
    return array(
        'LWNFSE_AMBIENTE' => 'homologacao',
        'LWNFSE_URL_BASE_HOMOLOGACAO' => 'https://hml.nfse.lideraweb.com/v1',
        'LWNFSE_PREFIXO_ID_OPERACAO' => 'LW-NFS-',
        'LWNFSE_REG_AP_TRIB_SN' => '0',
        'LWNFSE_ISS_RETIDO' => '0',
    );
}

// As chaves novas do kit 1.0.0 como o DDL as grava: todas desligadas.
function fixture_cfg_chaves_novas_desligadas()
{
    return array(
        'LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '0',
        'LWNFSE_ENVIAR_IM' => '',
        'LWNFSE_INSCRICAO_MUNICIPAL' => '',
        'LWNFSE_IBSCBS_ENVIAR' => '',
        'LWNFSE_TOT_TRIB_FORMATO' => '',
        'LWNFSE_P_TOT_TRIB_SN' => '',
        'LWNFSE_P_TOT_TRIB_FED' => '',
        'LWNFSE_P_TOT_TRIB_EST' => '',
        'LWNFSE_P_TOT_TRIB_MUN' => '',
        'LWNFSE_COLUNAS_V_TOT_TRIB' => '',
    );
}

function fixture_nota_base()
{
    return array(
        'nfsid' => '101',
        'nfscompetencia' => '2026-11-30',
        'nfsvalortotal' => '1500.00',
        'nfsdescricao' => 'Desenvolvimento e licenciamento de software sob encomenda',
        'nfsinformacoes' => null,
        'nfscodmunicipio' => '3106200',
        'nfsaliquota' => null,
        'nfsiss_retido' => '0',
        'nfsstatus' => 'Gerada',
        'nfslwstatus' => null,
        'nfslwnotaid' => null,
        'nfsidoperacao' => null,
        'ctncodigo' => '010501',
        'ctmcodigo' => '001',
        'nbscodigo' => '1.1501.10.00',
        'pesid' => '1',
        'pesnome' => 'CLIENTE EXEMPLO LTDA',
        'pescpfcnpj' => '11.222.333/0001-81',
        'pesemail' => 'contato@example.com',
        'pestelefone' => '3100000000',
        'pespais' => 'Brasil',
        'peslogradouro' => 'Av. Teste',
        'pesnumero' => '500',
        'pescomplemento' => null,
        'pesbairro' => 'Savassi',
        'pescep' => '30130-010',
        'pescodigomunicipio' => '3106200',
        'nfsvtottribfed' => '12.34',
        'nfsvtottribest' => '0',
        'nfsvtottribmun' => '45.60',
    );
}

// Casos: nome => array(nota, cfg). Cobrem tomador CNPJ com endereço, CPF
// sem endereço, ISS retido no Simples, sem tomador, informações
// complementares e reenvio de nota rejeitada.
function fixture_casos()
{
    $casos = array();
    $base = fixture_nota_base();
    $cfg = fixture_cfg_base();

    $casos['cnpj_com_endereco'] = array($base, $cfg);

    $cpf = $base;
    $cpf['nfsid'] = '102';
    $cpf['pesnome'] = 'PESSOA FISICA EXEMPLO';
    $cpf['pescpfcnpj'] = '123.456.789-09';
    foreach (array('peslogradouro', 'pesnumero', 'pesbairro', 'pescep', 'pescodigomunicipio') as $c) {
        $cpf[$c] = null;
    }
    $cpf['nfsinformacoes'] = 'Referente a novembro de 2026.';
    $casos['cpf_sem_endereco_com_informacoes'] = array($cpf, $cfg);

    $retido = $base;
    $retido['nfsid'] = '103';
    $retido['nfsiss_retido'] = '1';
    $retido['nfsaliquota'] = '3.5000';
    $cfgSimples = $cfg;
    $cfgSimples['LWNFSE_REG_AP_TRIB_SN'] = '1';
    $casos['iss_retido_simples'] = array($retido, $cfgSimples);

    $semTomador = $base;
    $semTomador['nfsid'] = '104';
    $semTomador['pesid'] = null;
    $casos['sem_tomador'] = array($semTomador, $cfg);

    $rejeitada = $base;
    $rejeitada['nfsid'] = '105';
    $rejeitada['nfslwstatus'] = 'rejeitada';
    $rejeitada['nfsidoperacao'] = 'LW-NFS-105';
    $rejeitada['nbscodigo'] = null;
    $casos['reenvio_de_rejeitada'] = array($rejeitada, $cfg);

    $invalida = $base;
    $invalida['nfsid'] = '106';
    $invalida['ctncodigo'] = '12';
    $invalida['nfsdescricao'] = '';
    $casos['invalida'] = array($invalida, $cfg);

    return $casos;
}

// Combinações das chaves da apiDetalhe já testadas no kit 1.0.0 (ligadas,
// desligadas e inválidas). Cada uma é somada à configuração do caso.
function fixture_combinacoes_cfg()
{
    $vTotTrib = 'nfsvtottribfed,nfsvtottribest,nfsvtottribmun';
    return array(
        'sem_chaves' => array(),
        'chaves_desligadas' => fixture_cfg_chaves_novas_desligadas(),
        'reg_ap_trib_sn_1' => array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '1'),
        'reg_ap_trib_sn_2' => array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '2'),
        'reg_ap_trib_sn_3' => array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '3'),
        'reg_ap_trib_sn_invalido' => array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '4'),
        'im_sim' => array('LWNFSE_ENVIAR_IM' => 'sim'),
        'im_sim_com_im' => array('LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345'),
        'im_nao_com_im' => array('LWNFSE_ENVIAR_IM' => 'nao', 'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345'),
        'im_sem_envio' => array('LWNFSE_INSCRICAO_MUNICIPAL' => '0012345'),
        'im_invalida' => array('LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '1234567890123456'),
        'im_envio_invalido' => array('LWNFSE_ENVIAR_IM' => 'talvez'),
        'ibscbs_sim' => array('LWNFSE_IBSCBS_ENVIAR' => 'sim'),
        'ibscbs_nao' => array('LWNFSE_IBSCBS_ENVIAR' => 'nao'),
        'ibscbs_invalido' => array('LWNFSE_IBSCBS_ENVIAR' => '2'),
        'p_tot_trib_sn' => array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN', 'LWNFSE_P_TOT_TRIB_SN' => '6.5'),
        'p_tot_trib_sn_invalido' => array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN', 'LWNFSE_P_TOT_TRIB_SN' => '100.01'),
        'p_tot_trib' => array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTrib', 'LWNFSE_P_TOT_TRIB_FED' => '13.45',
            'LWNFSE_P_TOT_TRIB_EST' => '0', 'LWNFSE_P_TOT_TRIB_MUN' => '100.00'),
        'p_tot_trib_incompleto' => array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTrib', 'LWNFSE_P_TOT_TRIB_FED' => '1',
            'LWNFSE_P_TOT_TRIB_EST' => '2'),
        'v_tot_trib' => array('LWNFSE_TOT_TRIB_FORMATO' => 'vTotTrib', 'LWNFSE_COLUNAS_V_TOT_TRIB' => $vTotTrib),
        'v_tot_trib_colunas_invalidas' => array('LWNFSE_TOT_TRIB_FORMATO' => 'vTotTrib',
            'LWNFSE_COLUNAS_V_TOT_TRIB' => 'nfsvtottribfed,nfsvtottribest'),
        'tot_trib_formato_invalido' => array('LWNFSE_TOT_TRIB_FORMATO' => 'ambos'),
        'todas_ligadas' => array('LWNFSE_ENVIAR_REG_AP_TRIB_SN' => '1', 'LWNFSE_REG_AP_TRIB_SN' => '2',
            'LWNFSE_ENVIAR_IM' => 'sim', 'LWNFSE_INSCRICAO_MUNICIPAL' => '0012345',
            'LWNFSE_IBSCBS_ENVIAR' => 'sim', 'LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN',
            'LWNFSE_P_TOT_TRIB_SN' => '0'),
    );
}

// Colunas opcionais da nota (kit 1.1.0): as 30 da tabela notafiscal, a
// chave do intermediário e os 11 alias da view.
function fixture_colunas_novas()
{
    return array(
        'nfsregaptribsn', 'nfsenviarim', 'nfsemitim', 'nfsibscbsenviar', 'nfsibscbscindop', 'nfsibscbscst',
        'nfsibscbscclasstrib', 'nfstottribformato', 'nfsptottribsn', 'nfsptottribfed', 'nfsptottribest',
        'nfsptottribmun', 'nfsvtottribfed', 'nfsvtottribest', 'nfsvtottribmun', 'nfstribissqn', 'nfstpimunidade',
        'nfstpsusp', 'nfsnprocesso', 'nfstpretissqn', 'nfspiscofinscst', 'nfsvbcpiscofins', 'nfspaliqpis',
        'nfspaliqcofins', 'nfsvpis', 'nfsvcofins', 'nfstpretpiscofins', 'nfsvretcp', 'nfsvretirrf', 'nfsvretcsll',
        'nfs_itmpesid',
    );
}

function fixture_alias_novos()
{
    return array('itmid', 'itmnome', 'itmcpfcnpj', 'itmemail', 'itmtelefone', 'itmcep', 'itmlogradouro', 'itmnumero',
        'itmcomplemento', 'itmbairro', 'itmcodigomunicipio');
}

// Intermediário fictício completo (mesmos documentos de exemplo).
function fixture_intermediario()
{
    return array(
        'nfs_itmpesid' => '2', 'itmid' => '2', 'itmnome' => 'PESSOA FISICA EXEMPLO', 'itmcpfcnpj' => '123.456.789-09',
        'itmemail' => 'pessoa@example.com', 'itmtelefone' => '+55 (31) 0000-0001', 'itmcep' => '32000-000',
        'itmlogradouro' => 'Rua Exemplo', 'itmnumero' => '42', 'itmcomplemento' => 'Sala 2', 'itmbairro' => 'Centro',
        'itmcodigomunicipio' => '3118601',
    );
}

// Notas que, somadas, preenchem todas as colunas novas e todos os campos
// do contrato. Os formatos do totTrib, a imunidade e a suspensão se
// excluem na prática fiscal, por isso mais de uma nota.
function fixture_notas_com_todas_as_colunas()
{
    $base = fixture_nota_base();
    $base['pescomplemento'] = 'Conjunto 1';
    $base['nfsinformacoes'] = 'Referente a novembro de 2026.';
    $comum = array(
        'nfsregaptribsn' => '2', 'nfsenviarim' => 'sim', 'nfsemitim' => '0012345',
        'nfsibscbsenviar' => 'sim', 'nfsibscbscindop' => '020101', 'nfsibscbscst' => '000', 'nfsibscbscclasstrib' => '000001',
        'nfspiscofinscst' => '01', 'nfsvbcpiscofins' => '1500.00', 'nfspaliqpis' => '0.65', 'nfspaliqcofins' => '3.00',
        'nfsvpis' => '9.75', 'nfsvcofins' => '45.00', 'nfstpretpiscofins' => '0',
        'nfsvretcp' => '0.00', 'nfsvretirrf' => '22.50', 'nfsvretcsll' => '15.00',
    );
    $cfg = array_merge(fixture_cfg_base(), fixture_cfg_chaves_novas_desligadas());

    $imune = array_merge($base, $comum, fixture_intermediario(), array('nfsid' => '201',
        'nfstottribformato' => 'pTotTribSN', 'nfsptottribsn' => '6.00',
        'nfstribissqn' => '2', 'nfstpimunidade' => '3', 'nfstpretissqn' => '1'));
    $suspensa = array_merge($base, $comum, array('nfsid' => '202',
        'nfstottribformato' => 'pTotTrib', 'nfsptottribfed' => '13.45', 'nfsptottribest' => '0.00', 'nfsptottribmun' => '2.00',
        'nfstribissqn' => '1', 'nfstpsusp' => '1', 'nfsnprocesso' => '000000000000000000000000000001'));
    $valores = array_merge($base, $comum, array('nfsid' => '203',
        'nfstottribformato' => 'vTotTrib', 'nfsvtottribfed' => '150.00', 'nfsvtottribest' => '0.00', 'nfsvtottribmun' => '30.00'));
    // aliquotaSimples e issRetido: ISS retido no Simples, como no 1.0.0.
    $casos = fixture_casos();
    return array(
        'imune_ptottribsn' => array($imune, $cfg),
        'suspensa_ptottrib' => array($suspensa, $cfg),
        'valores_vtottrib' => array($valores, $cfg),
        'iss_retido_simples' => array($casos['iss_retido_simples'][0], array_merge($casos['iss_retido_simples'][1],
            fixture_cfg_chaves_novas_desligadas())),
    );
}
