<?php
// Notas de fixture para o teste de regressão da requisição.
//
// Cada caso é uma linha da notafiscal_vw (dados FICTÍCIOS) e uma
// configuração. requisicoes-1.1.0.json guarda o que a biblioteca do kit
// 1.1.0 montava para cada caso de fixture_casos() e de
// fixture_casos_validacao_local(), combinado com cada configuração de
// fixture_combinacoes_cfg(), e para cada nota de
// fixture_notas_com_todas_as_colunas(). A biblioteca atual tem de montar
// exatamente o mesmo, exceto a lista fechada de diferenças escrita no
// teste de regressão.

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

// Casos da validação local: notas que a versão anterior recusava por regra
// que a API e a Sefin decidem (e que agora seguem para a API), notas que
// continuam recusadas por formato e notas com valor fora do formato do
// contrato, que a versão anterior arredondava ou convertia.
function fixture_casos_validacao_local()
{
    $casos = array();
    $base = fixture_nota_base();
    $cfg = fixture_cfg_base();
    $cfgSimples = $cfg;
    $cfgSimples['LWNFSE_REG_AP_TRIB_SN'] = '1';
    $semEndereco = array('peslogradouro' => null, 'pesnumero' => null, 'pesbairro' => null, 'pescep' => null,
        'pescodigomunicipio' => null);
    $cpf = array('pesnome' => 'PESSOA FISICA EXEMPLO', 'pescpfcnpj' => '123.456.789-09');

    // Regras que saem do kit: a nota segue para a API.
    $casos['regra_documento_cnpj_dv_invalido'] = array(array_merge($base, array('nfsid' => '301',
        'pescpfcnpj' => '11.222.333/0001-00')), $cfg);
    $casos['regra_documento_cpf_dv_invalido'] = array(array_merge($base, $semEndereco, array('nfsid' => '302',
        'pesnome' => 'PESSOA FISICA EXEMPLO', 'pescpfcnpj' => '123.456.789-00')), $cfg);
    $casos['regra_ctm_000'] = array(array_merge($base, array('nfsid' => '303', 'ctmcodigo' => '000')), $cfg);
    $casos['regra_ctm_vazio'] = array(array_merge($base, array('nfsid' => '304', 'ctmcodigo' => null)), $cfg);
    $casos['regra_ctm_espacos'] = array(array_merge($base, array('nfsid' => '305', 'ctmcodigo' => '   ')), $cfg);
    $casos['regra_valor_zero'] = array(array_merge($base, array('nfsid' => '306', 'nfsvalortotal' => '0.00')), $cfg);
    $casos['regra_retido_aliquota_acima_da_faixa'] = array(array_merge($base, array('nfsid' => '307',
        'nfsiss_retido' => '1', 'nfsaliquota' => '6.0000')), $cfgSimples);
    $casos['regra_retido_aliquota_abaixo_da_faixa'] = array(array_merge($base, array('nfsid' => '308',
        'nfsiss_retido' => '1', 'nfsaliquota' => '1.0000')), $cfgSimples);
    $casos['regra_retido_simples_sem_aliquota'] = array(array_merge($base, array('nfsid' => '309',
        'nfsiss_retido' => '1', 'nfsaliquota' => null)), $cfgSimples);
    $cfgRegimeVazio = $cfg;
    $cfgRegimeVazio['LWNFSE_REG_AP_TRIB_SN'] = '';
    $casos['regra_retido_regime_vazio'] = array(array_merge($base, array('nfsid' => '310',
        'nfsiss_retido' => '1', 'nfsaliquota' => '3.5000')), $cfgRegimeVazio);
    $casos['regra_retido_sem_tomador'] = array(array_merge($base, array('nfsid' => '311',
        'nfsiss_retido' => '1', 'pesid' => null)), $cfg);
    $casos['regra_retido_cpf_sem_endereco'] = array(array_merge($base, $semEndereco, $cpf, array('nfsid' => '312',
        'nfsiss_retido' => '1')), $cfg);
    $casos['regra_cnpj_sem_endereco'] = array(array_merge($base, $semEndereco, array('nfsid' => '313')), $cfg);
    $cfgNbs = $cfg;
    $cfgNbs['LWNFSE_EXIGIR_NBS'] = '1';
    $casos['regra_nbs_exigido_sem_nbs'] = array(array_merge($base, array('nfsid' => '314', 'nbscodigo' => null)), $cfgNbs);
    $cfgSnAcima = $cfg;
    $cfgSnAcima['LWNFSE_TOT_TRIB_FORMATO'] = 'pTotTribSN';
    $cfgSnAcima['LWNFSE_P_TOT_TRIB_SN'] = '150.00';
    $casos['regra_percentual_sn_acima_de_100'] = array(array_merge($base, array('nfsid' => '315')), $cfgSnAcima);
    $cfgPAcima = $cfg;
    $cfgPAcima['LWNFSE_TOT_TRIB_FORMATO'] = 'pTotTrib';
    $cfgPAcima['LWNFSE_P_TOT_TRIB_FED'] = '150.00';
    $cfgPAcima['LWNFSE_P_TOT_TRIB_EST'] = '0';
    $cfgPAcima['LWNFSE_P_TOT_TRIB_MUN'] = '999.99';
    $casos['regra_percentual_ptottrib_acima_de_100'] = array(array_merge($base, array('nfsid' => '316')), $cfgPAcima);

    // Formato e combinação estrutural: continuam recusados.
    $casos['formato_documento_curto'] = array(array_merge($base, array('nfsid' => '321', 'pescpfcnpj' => '123')), $cfg);
    $casos['formato_documento_ausente'] = array(array_merge($base, array('nfsid' => '322', 'pescpfcnpj' => null)), $cfg);
    $casos['formato_ctm_quatro_digitos'] = array(array_merge($base, array('nfsid' => '323', 'ctmcodigo' => '1234')), $cfg);
    $casos['formato_ctm_sem_digitos'] = array(array_merge($base, array('nfsid' => '324', 'ctmcodigo' => 'abc')), $cfg);
    $casos['formato_valor_negativo'] = array(array_merge($base, array('nfsid' => '325', 'nfsvalortotal' => '-10.00')), $cfg);
    $cfgSnQuatro = $cfg;
    $cfgSnQuatro['LWNFSE_TOT_TRIB_FORMATO'] = 'pTotTribSN';
    $cfgSnQuatro['LWNFSE_P_TOT_TRIB_SN'] = '1000.00';
    $casos['formato_percentual_quatro_digitos'] = array(array_merge($base, array('nfsid' => '327')), $cfgSnQuatro);
    $casos['formato_tomador_exterior'] = array(array_merge($base, array('nfsid' => '328', 'pespais' => 'Argentina')), $cfg);
    $casos['formato_endereco_incompleto'] = array(array_merge($base, $semEndereco, $cpf, array('nfsid' => '326',
        'pescep' => '30130-010')), $cfg);

    // Casas decimais: zeros além da segunda casa não mudam o valor; casa
    // significativa além da segunda, vírgula ou texto deixam de ser
    // convertidos em silêncio.
    $casos['casas_valor_zeros_a_direita'] = array(array_merge($base, array('nfsid' => '331',
        'nfsvalortotal' => '1500.5000')), $cfg);
    $casos['casas_valor_tres_casas'] = array(array_merge($base, array('nfsid' => '332', 'nfsvalortotal' => '1500.123')), $cfg);
    $casos['casas_valor_virgula'] = array(array_merge($base, array('nfsid' => '333', 'nfsvalortotal' => '1500,50')), $cfg);
    $casos['casas_aliquota_quatro_casas'] = array(array_merge($base, array('nfsid' => '334',
        'nfsiss_retido' => '1', 'nfsaliquota' => '3.4567')), $cfgSimples);

    return $casos;
}

// Combinações das chaves da apiDetalhe (ligadas, desligadas e inválidas).
// Cada uma é somada à configuração do caso.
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
