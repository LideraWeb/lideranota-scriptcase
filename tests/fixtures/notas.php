<?php
// Notas de fixture para o teste de regressão da requisição.
//
// Cada caso é uma linha da notafiscal_vw (dados FICTÍCIOS) e uma
// configuração. requisicoes-antes.json guarda o que a biblioteca ANTERIOR
// ao kit 1.0.0 montava para cada caso: com as chaves novas desligadas, a
// biblioteca do kit tem de montar exatamente o mesmo.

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
