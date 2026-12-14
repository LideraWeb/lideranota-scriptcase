<?php
// Validação local só de formato e de combinação estrutural do contrato.
// Regras de presença, de faixa e de dígito verificador ficam com a API
// LideraNota e a Sefin: a nota que a versão anterior recusava por elas
// segue para a API com o campo como informado. Números vão sem
// arredondamento: fora do formato do contrato, recusa local.

function validacao_montar($colunas, $cfgExtra = array())
{
    $cfg = array_merge(fixture_cfg_base(), fixture_cfg_chaves_novas_desligadas(), $cfgExtra);
    return lwnfse_montar_nota(array_merge(fixture_nota_base(), $colunas), $cfg);
}

function validacao_sem_endereco()
{
    return array('peslogradouro' => null, 'pesnumero' => null, 'pesbairro' => null, 'pescep' => null,
        'pescodigomunicipio' => null);
}

function validacao_aceita($r, $rotulo)
{
    confere($r['ok'], "$rotulo: deveria seguir para a API, erros: " . json_encode($r['erros'], JSON_UNESCAPED_UNICODE));
}

function validacao_recusa_em($r, $campo, $rotulo)
{
    confere(!$r['ok'], "$rotulo: deveria recusar localmente");
    $campos = array();
    foreach ($r['erros'] as $erro) {
        $campos[] = $erro['campo'];
    }
    confere(in_array($campo, $campos, true), "$rotulo: erro esperado em $campo, obtidos: " . implode(', ', $campos));
}

// ---------------------------------------------------------------------
// Regras que saem do kit: a nota vai, com o campo como informado
// ---------------------------------------------------------------------

function teste_validacao_documento_sem_digito_verificador()
{
    $r = validacao_montar(array('pescpfcnpj' => '11.222.333/0001-00'));
    validacao_aceita($r, 'CNPJ com dígito verificador inválido');
    confere_igual('11222333000100', $r['nota']['tomador']['documento'], 'documento como informado');
    $r = validacao_montar(array_merge(validacao_sem_endereco(), array('pescpfcnpj' => '111.111.111-11')));
    validacao_aceita($r, 'CPF de dígitos repetidos');
    $r = validacao_montar(array('pescpfcnpj' => '12.ABC.345/01DE-00'));
    validacao_aceita($r, 'CNPJ alfanumérico com dígito verificador inválido');
    confere_igual('12ABC34501DE00', $r['nota']['tomador']['documento'], 'CNPJ alfanumérico como informado');
}

function teste_validacao_codigo_municipal_000_e_vazio()
{
    $r = validacao_montar(array('ctmcodigo' => '000'));
    validacao_aceita($r, 'cTribMun 000');
    confere_igual('000', $r['nota']['servico']['codigoTributacaoMunicipal'], '000 vai como 000');
    foreach (array('nulo' => null, 'vazio' => '', 'espaços' => '   ') as $rotulo => $valor) {
        $r = validacao_montar(array('ctmcodigo' => $valor));
        validacao_aceita($r, "cTribMun $rotulo");
        confere(!array_key_exists('codigoTributacaoMunicipal', $r['nota']['servico']), "cTribMun $rotulo omitido");
        confere_igual(array('codigoTributacaoNacional', 'descricao', 'codigoNbs', 'codigoMunicipioPrestacao'),
            array_keys($r['nota']['servico']), "cTribMun $rotulo: demais campos na ordem de sempre");
    }
    $nota = fixture_nota_base();
    unset($nota['ctmcodigo']);
    $r = lwnfse_montar_nota($nota, fixture_cfg_base());
    validacao_aceita($r, 'cTribMun ausente da view');
    confere(!array_key_exists('codigoTributacaoMunicipal', $r['nota']['servico']), 'cTribMun ausente omitido');
    // Informado, segue a normalização de sempre (zeros à esquerda).
    $r = validacao_montar(array('ctmcodigo' => '7'));
    confere_igual('007', $r['nota']['servico']['codigoTributacaoMunicipal'], 'zeros à esquerda');
}

function teste_validacao_valor_zero_vai()
{
    foreach (array('0', '0.00', '0.0000') as $valor) {
        $r = validacao_montar(array('nfsvalortotal' => $valor));
        validacao_aceita($r, "valor $valor");
        confere(strpos(lwnfse_json($r['nota']), '"valorServico":0,') !== false, "valor $valor vai como 0");
    }
}

function teste_validacao_aliquota_fora_da_faixa_vai()
{
    $cfg = array('LWNFSE_REG_AP_TRIB_SN' => '1');
    foreach (array('6.0000' => 6.0, '1.0000' => 1.0, '0.00' => 0.0, '9.99' => 9.99) as $bruta => $esperada) {
        $r = validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => $bruta), $cfg);
        validacao_aceita($r, "alíquota $bruta");
        confere_igual($esperada, $r['nota']['valores']['aliquotaSimples'], "alíquota $bruta como informada");
    }
}

function teste_validacao_retencao_sem_aliquota_sem_regime_sem_tomador_e_sem_endereco()
{
    // Regime 1 com retenção e sem alíquota: a nota vai sem ela.
    foreach (array('LWNFSE_ALIQUOTA_SIMPLES ausente' => array(), 'LWNFSE_ALIQUOTA_SIMPLES vazia' => array('LWNFSE_ALIQUOTA_SIMPLES' => ''))
        as $rotulo => $extra) {
        $r = validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => null), array_merge(array('LWNFSE_REG_AP_TRIB_SN' => '1'), $extra));
        validacao_aceita($r, "regime 1 sem alíquota, $rotulo");
        confere(!isset($r['nota']['valores']['aliquotaSimples']), "regime 1 sem alíquota, $rotulo: vai sem ela");
    }
    // Regime não configurado com retenção.
    $r = validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => '3.5000'), array('LWNFSE_REG_AP_TRIB_SN' => ''));
    validacao_aceita($r, 'retenção com regime vazio');
    confere(!isset($r['nota']['valores']['aliquotaSimples']), 'sem regime 1, a alíquota não vai');
    // Retenção sem tomador.
    $r = validacao_montar(array('nfsiss_retido' => '1', 'pesid' => null));
    validacao_aceita($r, 'retenção sem tomador');
    confere(!isset($r['nota']['tomador']), 'sem tomador');
    confere_igual(true, $r['nota']['valores']['issRetido'], 'issRetido');
    // Retenção com tomador CPF sem endereço.
    $r = validacao_montar(array_merge(validacao_sem_endereco(), array('nfsiss_retido' => '1', 'pescpfcnpj' => '123.456.789-09')));
    validacao_aceita($r, 'retenção sem endereço do tomador');
    confere(!isset($r['nota']['tomador']['endereco']), 'tomador sem endereço');
    // Tomador CNPJ sem endereço.
    $r = validacao_montar(validacao_sem_endereco());
    validacao_aceita($r, 'tomador CNPJ sem endereço');
    confere(!isset($r['nota']['tomador']['endereco']), 'CNPJ sem endereço');
}

function teste_validacao_nbs_nao_e_exigido()
{
    // LWNFSE_EXIGIR_NBS saiu: ligada num banco existente, é ignorada.
    $r = validacao_montar(array('nbscodigo' => null), array('LWNFSE_EXIGIR_NBS' => '1'));
    validacao_aceita($r, 'sem NBS com LWNFSE_EXIGIR_NBS ligada');
    confere(!isset($r['nota']['servico']['codigoNbs']), 'NBS omitido');
    // Informado, o formato continua conferido.
    validacao_recusa_em(validacao_montar(array('nbscodigo' => '1.1501.10')), 'servico.codigoNbs', 'NBS com 7 dígitos');
}

function teste_validacao_percentual_da_apidetalhe_sem_teto()
{
    foreach (array('100.01', '150.00', '999.99') as $percentual) {
        $r = validacao_montar(array(), array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN', 'LWNFSE_P_TOT_TRIB_SN' => $percentual));
        validacao_aceita($r, "pTotTribSN $percentual");
        confere_igual(array('pTotTribSN' => $percentual), $r['nota']['valores']['totTrib'], "pTotTribSN $percentual como está");
    }
    $r = validacao_montar(array(), array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTrib', 'LWNFSE_P_TOT_TRIB_FED' => '150.00',
        'LWNFSE_P_TOT_TRIB_EST' => '0', 'LWNFSE_P_TOT_TRIB_MUN' => '999.99'));
    validacao_aceita($r, 'pTotTrib acima de 100');
    confere_igual(array('pTotTrib' => array('pTotTribFed' => '150.00', 'pTotTribEst' => '0', 'pTotTribMun' => '999.99')),
        $r['nota']['valores']['totTrib'], 'pTotTrib como está');
    // Formato: até 3 dígitos antes do ponto e até 2 casas.
    foreach (array('1000.00', '6.505', '6,50', '-1') as $percentual) {
        validacao_recusa_em(validacao_montar(array(), array('LWNFSE_TOT_TRIB_FORMATO' => 'pTotTribSN',
            'LWNFSE_P_TOT_TRIB_SN' => $percentual)), 'valores.totTrib.pTotTribSN', "pTotTribSN $percentual");
    }
}

// ---------------------------------------------------------------------
// Formato e combinação estrutural: continuam recusados
// ---------------------------------------------------------------------

function teste_validacao_formato_continua_recusado()
{
    foreach (array('123', '1234567890123', '112223330001A1', '') as $documento) {
        validacao_recusa_em(validacao_montar(array('pescpfcnpj' => $documento)), 'tomador.documento', "documento '$documento'");
    }
    validacao_recusa_em(validacao_montar(array('pescpfcnpj' => null)), 'tomador.documento', 'documento ausente');
    validacao_recusa_em(validacao_montar(array('pesnome' => '')), 'tomador.nome', 'tomador sem nome');
    // Endereço tudo ou nada.
    validacao_recusa_em(validacao_montar(array_merge(validacao_sem_endereco(), array('pescep' => '30130-010'))),
        'tomador.endereco', 'endereço incompleto');
    validacao_recusa_em(validacao_montar(array('pescep' => '3013')), 'tomador.endereco.cep', 'CEP curto');
    // Código municipal com mais de 3 dígitos ou sem dígito.
    validacao_recusa_em(validacao_montar(array('ctmcodigo' => '1234')), 'servico.codigoTributacaoMunicipal', 'cTribMun 1234');
    validacao_recusa_em(validacao_montar(array('ctmcodigo' => 'abc')), 'servico.codigoTributacaoMunicipal', 'cTribMun abc');
    // Valor negativo, ausente ou com casa significativa além da segunda.
    foreach (array('-10.00', '-0.01', '1500.123', '1500.001', '1500,50', '1.500,00', '.50', '1500.', '5.',
        '+5', '+1500.00', '1e3', '1E3', 'abc', '1234567890123456.00') as $valor) {
        validacao_recusa_em(validacao_montar(array('nfsvalortotal' => $valor)), 'valores.valorServico', "valor '$valor'");
    }
    validacao_recusa_em(validacao_montar(array('nfsvalortotal' => null)), 'valores.valorServico', 'valor ausente');
    // Alíquota fora do formato (TSDec1V2: 1 dígito antes do ponto).
    foreach (array('3.4567', '3.455', '12.00', '-3.50', '3,50', '+3.50', '.50', '5.') as $aliquota) {
        validacao_recusa_em(validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => $aliquota),
            array('LWNFSE_REG_AP_TRIB_SN' => '1')), 'valores.aliquotaSimples', "alíquota '$aliquota'");
    }
    validacao_recusa_em(validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => null),
        array('LWNFSE_REG_AP_TRIB_SN' => '1', 'LWNFSE_ALIQUOTA_SIMPLES' => '3.456')), 'valores.aliquotaSimples',
        'LWNFSE_ALIQUOTA_SIMPLES com 3 casas');
    // Texto de mesmo valor fora do formato (sinal, ponto sem dígito antes
    // ou depois, expoente) também é recusado: antes era convertido.
    foreach (array('+3.50', '.50', '3.', '3e0', '+5') as $aliquota) {
        validacao_recusa_em(validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => null),
            array('LWNFSE_REG_AP_TRIB_SN' => '1', 'LWNFSE_ALIQUOTA_SIMPLES' => $aliquota)), 'valores.aliquotaSimples',
            "LWNFSE_ALIQUOTA_SIMPLES '$aliquota'");
    }
}

// Tomador do exterior continua recusado: o contrato só aceita tomador
// nacional (documento e endereço nacionais).
function teste_validacao_tomador_do_exterior_continua_recusado()
{
    foreach (array('Argentina', 'Portugal') as $pais) {
        validacao_recusa_em(validacao_montar(array('pespais' => $pais)), 'tomador', "tomador de $pais");
    }
    foreach (array('Brasil', 'BR', 'brazil', '', null) as $pais) {
        validacao_aceita(validacao_montar(array('pespais' => $pais)), 'tomador nacional ' . var_export($pais, true));
    }
}

// Lista branca de serviços do próprio integrador (LWNFSE_SERVICOS_PERMITIDOS)
// continua: ligada, o código fora dela é recusado antes do envio; vazia,
// não filtra.
function teste_validacao_lista_de_servicos_permitidos_continua()
{
    foreach (array('070201', '070201,140101', ' 07.02.01 , 14.01.01 ') as $lista) {
        validacao_recusa_em(validacao_montar(array(), array('LWNFSE_SERVICOS_PERMITIDOS' => $lista)),
            'servico.codigoTributacaoNacional', "serviço 010501 fora da lista '$lista'");
    }
    foreach (array('010501', '070201,010501', ' 01.05.01 , 07.02.01 ') as $lista) {
        $r = validacao_montar(array(), array('LWNFSE_SERVICOS_PERMITIDOS' => $lista));
        validacao_aceita($r, "serviço 010501 na lista '$lista'");
        confere_igual('010501', $r['nota']['servico']['codigoTributacaoNacional'], "lista '$lista': código como informado");
    }
    foreach (array('', '   ', ',') as $lista) {
        validacao_aceita(validacao_montar(array(), array('LWNFSE_SERVICOS_PERMITIDOS' => $lista)), "lista '$lista' sem filtro");
    }
    validacao_aceita(validacao_montar(array()), 'chave ausente sem filtro');
}

// ---------------------------------------------------------------------
// Números sem arredondamento
// ---------------------------------------------------------------------

function teste_validacao_numeros_sem_arredondamento()
{
    $casos = array('1500.00' => 1500.0, '1500' => 1500.0, '1500.5000' => 1500.5, '0.01' => 0.01, '0150.25' => 150.25,
        ' 99.90 ' => 99.9, '123456789012345.00' => 123456789012345.0);
    foreach ($casos as $texto => $numero) {
        $r = validacao_montar(array('nfsvalortotal' => $texto));
        validacao_aceita($r, "valor '$texto'");
        confere(is_float($r['nota']['valores']['valorServico']), "valor '$texto': número no JSON");
        confere_igual($numero, $r['nota']['valores']['valorServico'], "valor '$texto'");
    }
    // convalor tem precedência, com a mesma regra.
    validacao_recusa_em(validacao_montar(array('convalor' => '10.005')), 'valores.valorServico', 'convalor com 3 casas');
    $r = validacao_montar(array('convalor' => '10.50'));
    confere_igual(10.5, $r['nota']['valores']['valorServico'], 'convalor');
    // Alíquota: "3.5000" de DECIMAL(7,4) vale 3,50; da apiDetalhe, idem.
    $cfg = array('LWNFSE_REG_AP_TRIB_SN' => '1');
    $r = validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => '3.5000'), $cfg);
    confere_igual(3.5, $r['nota']['valores']['aliquotaSimples'], 'alíquota 3.5000');
    $r = validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => null), array_merge($cfg, array('LWNFSE_ALIQUOTA_SIMPLES' => '2.75')));
    confere_igual(2.75, $r['nota']['valores']['aliquotaSimples'], 'alíquota da apiDetalhe');
    // A mensagem cita o campo do contrato e o valor lido, sem corrigi-lo.
    $r = validacao_montar(array('nfsiss_retido' => '1', 'nfsaliquota' => '3.4567'), $cfg);
    confere(strpos($r['erros'][0]['mensagem'], '3.4567') !== false, 'mensagem com o valor lido');
    confere(!isset($r['nota']['valores']['aliquotaSimples']), 'alíquota recusada não vai no corpo');
    // Nenhum round() na montagem da nota.
    $biblioteca = ler_do_kit('biblioteca/lwNFSE_core.php');
    $inicio = strpos($biblioteca, 'function lwnfse_montar_nota(');
    $fim = strpos($biblioteca, "\n}\n", $inicio);
    $codigo = preg_replace('#^\s*//.*$#m', '', substr($biblioteca, $inicio, $fim - $inicio));
    foreach (array('round(', 'floor(', 'ceil(', 'number_format', 'sprintf', 'floatval') as $proibido) {
        confere(stripos($codigo, $proibido) === false, "lwnfse_montar_nota usa $proibido");
    }
    // A única conversão para número é a do texto já validado.
    preg_match_all('/\(float\)\s*\$(\w+)/', $codigo, $m);
    confere_igual(array('valorTexto', 'aliquotaTexto'), $m[1], 'conversão só do texto validado');
}

function teste_validacao_decimal_exato()
{
    $validos = array(array('3.5000', 1, '3.50'), array('0', 1, '0'), array('9.99', 1, '9.99'), array('007.10', 1, '7.10'),
        array('1500.00', 15, '1500.00'), array(1500, 15, '1500'), array('999999999999999.99', 15, '999999999999999.99'));
    foreach ($validos as $v) {
        confere_igual($v[2], lwnfse_decimal_exato($v[0], $v[1]), 'válido: ' . var_export($v[0], true));
    }
    foreach (array(array('10.00', 1), array('3.4567', 1), array('-1', 1), array('1,5', 1), array('', 1), array(null, 1),
        array(true, 1), array('1.', 1), array('1000000000000000', 15), array(array(), 15)) as $v) {
        confere_igual(null, lwnfse_decimal_exato($v[0], $v[1]), 'inválido: ' . var_export($v[0], true));
    }
}

// A condição de envio da aliquotaSimples é a de sempre: retenção e
// LWNFSE_REG_AP_TRIB_SN = 1. Fora disso não vai, mesmo informada.
function teste_validacao_condicao_de_envio_da_aliquota_inalterada()
{
    $nota = array('nfsiss_retido' => '1', 'nfsaliquota' => '3.5000');
    foreach (array('0', '2', '3', '4', '') as $regime) {
        $r = validacao_montar($nota, array('LWNFSE_REG_AP_TRIB_SN' => $regime));
        confere(!isset($r['nota']['valores']['aliquotaSimples']), "regime '$regime': alíquota não vai");
    }
    $r = validacao_montar(array('nfsiss_retido' => '0', 'nfsaliquota' => '3.5000'), array('LWNFSE_REG_AP_TRIB_SN' => '1'));
    confere(!isset($r['nota']['valores']['aliquotaSimples']), 'sem retenção: alíquota não vai');
    $r = validacao_montar(array('nfsiss_retido' => '0', 'nfsaliquota' => '3.4567'), array('LWNFSE_REG_AP_TRIB_SN' => '1'));
    validacao_aceita($r, 'sem retenção, alíquota com 4 casas não é lida');
    $r = validacao_montar($nota, array('LWNFSE_REG_AP_TRIB_SN' => '1'));
    confere_igual(array('valorServico', 'issRetido', 'aliquotaSimples'), array_keys($r['nota']['valores']), 'ordem em valores');
}

// ---------------------------------------------------------------------
// LWNFSE_EXIGIR_TOMADOR_ENDERECO removida
// ---------------------------------------------------------------------

function teste_validacao_chaves_de_exigencia_removidas()
{
    foreach (array('LWNFSE_EXIGIR_TOMADOR_ENDERECO', 'LWNFSE_EXIGIR_NBS') as $chave) {
        foreach (arquivos_do_kit() as $arquivo) {
            if ($arquivo === 'CHANGELOG.md' || $arquivo === 'docs/migracao.md'
                || strpos($arquivo, 'tests/') === 0 || strpos($arquivo, '.vscode/') === 0) {
                continue; // o CHANGELOG avisa a remoção; o guia ensina a remoção opcional e a volta; os testes a procuram
            }
            confere(strpos(ler_do_kit($arquivo), $chave) === false, "$arquivo ainda cita $chave");
        }
        $changelog = explode("\n## [", ler_do_kit('CHANGELOG.md'));
        confere(strpos($changelog[1], $chave) !== false, "CHANGELOG da versão atual sem o aviso da remoção de $chave");
        // Instalação com a chave ligada no banco: a nota não muda.
        foreach (fixture_casos() as $nome => $caso) {
            $caso[1] = array_diff_key($caso[1], array($chave => true));
            $sem = lwnfse_montar_nota($caso[0], $caso[1]);
            $com = lwnfse_montar_nota($caso[0], array_merge($caso[1], array($chave => '1')));
            confere_igual(lwnfse_json($sem['nota']), lwnfse_json($com['nota']), "$nome: corpo com $chave ligada");
            confere_igual($sem['erros'], $com['erros'], "$nome: erros com $chave ligada");
        }
    }
}
