<?php
// Regressão contra a versão anterior do kit: lwnfse_montar_nota() produz
// a mesma requisição que a biblioteca do kit 1.1.0, byte a byte (corpo,
// idOperacao e erros), para toda nota de fixtures/notas.php combinada com
// cada configuração de fixture_combinacoes_cfg(), com as colunas
// opcionais da nota ausentes, NULL e vazias, e para as notas com todas as
// colunas preenchidas.
//
// A saída esperada (fixtures/requisicoes-1.1.0.json) foi gerada uma vez
// pela biblioteca do kit 1.1.0. Ela contém, iguais, todos os casos das
// fixtures das versões anteriores (a 1.1.0 já reproduzia a 1.0.0 e a
// biblioteca anterior ao kit nesses casos).
//
// Só podem mudar as notas da LISTA FECHADA abaixo, e só do jeito escrito
// nela:
//   (a) notas que a 1.1.0 recusava localmente por regra que a API e a
//       Sefin decidem: o erro dessa regra sai (e, se for o único, a nota
//       passa a ser enviada); a recusa de formato que sobra tem mensagem
//       própria. Inclui as combinações da apiDetalhe com percentual do
//       totTrib acima de 100 (o teto sai, fica o formato até 999.99);
//   (b) notas com valor fora do formato do contrato que a 1.1.0
//       arredondava ou convertia em silêncio: passam a ser recusadas.
// Qualquer outra diferença reprova.

function regressao_msg_documento_1_1_0()
{
    return 'CPF/CNPJ do tomador ausente ou com dígito verificador inválido.';
}

function regressao_msg_documento()
{
    return 'CPF/CNPJ do tomador ausente ou fora do formato (11 dígitos, ou 14 caracteres com os 2 últimos numéricos).';
}

function regressao_msg_ctm_1_1_0()
{
    return 'Código de tributação municipal deve ter 3 dígitos e ser diferente de 000.';
}

function regressao_msg_ctm()
{
    return 'Código de tributação municipal fora do formato: até 3 dígitos (ex.: 001).';
}

function regressao_msg_valor_1_1_0()
{
    return 'Valor do serviço deve ser no mínimo 0,01.';
}

function regressao_msg_valor()
{
    return 'Valor do serviço ausente ou fora do formato: número sem sinal, com ponto, até 15 dígitos antes '
        . 'do ponto e até 2 casas decimais (ex.: 1500.00). O kit não arredonda: corrija na nota.';
}

function regressao_msg_aliquota($bruta)
{
    return 'Alíquota do Simples fora do formato: ' . $bruta . '. Informe em percentual '
        . '(3.5 = 3,5%), número sem sinal, com ponto, 1 dígito antes do ponto e até 2 casas decimais. '
        . 'O kit não arredonda: corrija na nota.';
}

// Erros da 1.1.0 de regras de presença e de combinação fiscal que saem do
// kit em toda nota da lista: alíquota do Simples exigida, faixa de 1,8 a
// 5, regime não configurado, tomador e endereço exigidos pela retenção e
// endereço exigido do tomador CNPJ. Uma nota pode ter mais de um deles,
// conforme a combinação da apiDetalhe.
function regressao_erro_de_regra_retirada($erro)
{
    $exatos = array(
        array('valores.aliquotaSimples', 'Prestador do Simples com ISS retido exige a alíquota efetiva do mês (1,8 a 5) em nfsaliquota.'),
        array('valores.aliquotaSimples', 'Configure LWNFSE_REG_AP_TRIB_SN para emitir com ISS retido: 0 = não optante do Simples, '
            . '1 = apura o ISSQN pelo Simples, 2 ou 3 = optante que apura fora do Simples.'),
        array('tomador', 'ISS retido exige tomador identificado.'),
        array('tomador.endereco', 'ISS retido exige o endereço do tomador.'),
        array('tomador.endereco', 'Tomador com CNPJ exige endereço; cadastre-o em pessoa.'),
        array('servico.codigoNbs', 'Este prestador exige o código NBS de 9 dígitos na nota.'),
    );
    if (in_array(array($erro['campo'], $erro['mensagem']), $exatos, true)) {
        return true;
    }
    return $erro['campo'] === 'valores.aliquotaSimples'
        && preg_match('/^Alíquota do Simples fora da faixa de 1,8 a 5: [0-9.]+\. Informe em percentual \(3\.5 = 3,5%\), não em fração\.$/u',
            $erro['mensagem']) === 1;
}

// A lista fechada. Para cada nota: os erros da 1.1.0 que saem (além dos de
// regressao_erro_de_regra_retirada), os que trocam de mensagem, o erro
// novo do formato do contrato e o ajuste do corpo. O ajuste só vale quando
// a 1.1.0 aplicou a regra naquela combinação (por exemplo, a alíquota só
// entra com LWNFSE_REG_AP_TRIB_SN = 1, que algumas combinações trocam).
function regressao_diferencas_esperadas()
{
    $dv = array('tomador.documento', regressao_msg_documento_1_1_0());
    $ctm = array('servico.codigoTributacaoMunicipal', regressao_msg_ctm_1_1_0());
    $valor = array('valores.valorServico', regressao_msg_valor_1_1_0());
    $semCtm = array('apagar' => array('servico', 'codigoTributacaoMunicipal'));
    $semValor = array('apagar' => array('valores', 'valorServico'));
    return array(
        // (a) regras que saem: a nota segue para a API.
        'regra_documento_cnpj_dv_invalido' => array('categoria' => 'a', 'sai' => array($dv)),
        'regra_documento_cpf_dv_invalido' => array('categoria' => 'a', 'sai' => array($dv)),
        'regra_ctm_000' => array('categoria' => 'a', 'sai' => array($ctm)),
        'regra_ctm_vazio' => array('categoria' => 'a', 'sai' => array($ctm), 'corpo' => $semCtm),
        'regra_ctm_espacos' => array('categoria' => 'a', 'sai' => array($ctm), 'corpo' => $semCtm),
        'regra_valor_zero' => array('categoria' => 'a', 'sai' => array($valor)),
        'regra_retido_aliquota_acima_da_faixa' => array('categoria' => 'a', 'corpo' => array('aliquota' => 6.0)),
        'regra_retido_aliquota_abaixo_da_faixa' => array('categoria' => 'a', 'corpo' => array('aliquota' => 1.0)),
        'regra_retido_simples_sem_aliquota' => array('categoria' => 'a'),
        'regra_retido_regime_vazio' => array('categoria' => 'a'),
        'regra_retido_sem_tomador' => array('categoria' => 'a'),
        'regra_retido_cpf_sem_endereco' => array('categoria' => 'a'),
        'regra_cnpj_sem_endereco' => array('categoria' => 'a'),
        'regra_nbs_exigido_sem_nbs' => array('categoria' => 'a'),
        'regra_percentual_sn_acima_de_100' => array('categoria' => 'a'),
        'regra_percentual_ptottrib_acima_de_100' => array('categoria' => 'a'),
        'formato_percentual_quatro_digitos' => array('categoria' => 'a'),
        // (a) a recusa continua, só por formato, com mensagem própria.
        'formato_documento_curto' => array('categoria' => 'a', 'troca' => array(array($dv, regressao_msg_documento()))),
        'formato_documento_ausente' => array('categoria' => 'a', 'troca' => array(array($dv, regressao_msg_documento()))),
        'formato_ctm_quatro_digitos' => array('categoria' => 'a', 'troca' => array(array($ctm, regressao_msg_ctm()))),
        'formato_ctm_sem_digitos' => array('categoria' => 'a', 'troca' => array(array($ctm, regressao_msg_ctm()))),
        'formato_valor_negativo' => array('categoria' => 'a', 'troca' => array(array($valor, regressao_msg_valor())),
            'corpo' => $semValor),
        // (b) valor fora do formato do contrato: recusa em vez de arredondar.
        'casas_valor_tres_casas' => array('categoria' => 'b', 'novo' => array('valores.valorServico', regressao_msg_valor()),
            'corpo' => $semValor),
        'casas_valor_virgula' => array('categoria' => 'b', 'novo' => array('valores.valorServico', regressao_msg_valor()),
            'corpo' => $semValor),
        'casas_aliquota_quatro_casas' => array('categoria' => 'b',
            'novo' => array('valores.aliquotaSimples', regressao_msg_aliquota('3.4567')),
            'corpo' => array('apagar' => array('valores', 'aliquotaSimples'))),
    );
}

// Combinações da apiDetalhe que mudam em qualquer nota: percentual do
// totTrib acima de 100 (o teto sai) e percentual ausente (a mensagem de
// formato deixa de citar o teto).
function regressao_combinacoes_que_mudam()
{
    return array('p_tot_trib_sn_invalido', 'p_tot_trib_incompleto');
}

// Teto de 100 do percentual do totTrib vindo da apiDetalhe: o erro da
// 1.1.0 sai quando o valor está no formato (até 3 dígitos antes do ponto,
// até 2 casas) e troca de mensagem quando não está. Saindo todos os erros
// do formato, o totTrib passa a ir com os valores da apiDetalhe.
// Devolve array(erros, totTrib|null, mudou).
function regressao_ajuste_percentual($erros, $cfg)
{
    $chaves = array('valores.totTrib.pTotTribSN' => 'SN', 'valores.totTrib.pTotTrib.pTotTribFed' => 'FED',
        'valores.totTrib.pTotTrib.pTotTribEst' => 'EST', 'valores.totTrib.pTotTrib.pTotTribMun' => 'MUN');
    $restantes = array();
    $mudou = false;
    foreach ($erros as $erro) {
        if (!isset($chaves[$erro['campo']]) || strpos($erro['mensagem'], 'deve ser percentual de 0 a 100') === false) {
            $restantes[] = $erro;
            continue;
        }
        $mudou = true;
        $valor = trim((string) lwnfse_cfg($cfg, 'LWNFSE_P_TOT_TRIB_' . $chaves[$erro['campo']], ''));
        if (preg_match('/^(0|[1-9][0-9]{0,2})(\.[0-9]{1,2})?$/', $valor) !== 1) {
            $erro['mensagem'] = 'LWNFSE_P_TOT_TRIB_' . $chaves[$erro['campo']]
                . ' deve ser percentual com ponto, até 3 dígitos antes do ponto e até 2 casas (ex.: '
                . ($chaves[$erro['campo']] === 'SN' ? '6.00' : '13.45') . ').';
            $restantes[] = $erro;
        }
    }
    $totTrib = null;
    if ($mudou) {
        $pendentes = 0;
        foreach ($restantes as $erro) {
            if (strpos($erro['campo'], 'valores.totTrib') === 0) {
                $pendentes++;
            }
        }
        $formato = trim((string) lwnfse_cfg($cfg, 'LWNFSE_TOT_TRIB_FORMATO', ''));
        if ($pendentes === 0 && $formato === 'pTotTribSN') {
            $totTrib = array('pTotTribSN' => trim((string) lwnfse_cfg($cfg, 'LWNFSE_P_TOT_TRIB_SN', '')));
        } elseif ($pendentes === 0 && $formato === 'pTotTrib') {
            $grupo = array();
            foreach (array('Fed' => 'FED', 'Est' => 'EST', 'Mun' => 'MUN') as $sufixo => $chave) {
                $grupo['pTotTrib' . $sufixo] = trim((string) lwnfse_cfg($cfg, 'LWNFSE_P_TOT_TRIB_' . $chave, ''));
            }
            $totTrib = array('pTotTrib' => $grupo);
        }
    }
    return array($restantes, $totTrib, $mudou);
}

// Campos cujos erros vêm antes dos da alíquota na montagem.
function regressao_erro_antes_da_aliquota($campo)
{
    foreach (array('competencia', 'valores.valorServico', 'servico.', 'tomador') as $prefixo) {
        if (strpos($campo, $prefixo) === 0) {
            return true;
        }
    }
    return false;
}

// Saída esperada da 1.2.0 para uma nota: a da 1.1.0, com o ajuste da
// lista fechada, se a nota ou a combinação estiver nela. Devolve
// array(saída, mudou).
function regressao_esperado($nome, $combo, $anterior, $cfg)
{
    $lista = regressao_diferencas_esperadas();
    $porNota = isset($lista[$nome]);
    $porCombinacao = in_array($combo, regressao_combinacoes_que_mudam(), true);
    if (!$porNota && !$porCombinacao) {
        return array($anterior, false);
    }
    $d = $porNota ? $lista[$nome] : array('categoria' => 'a');
    $sai = isset($d['sai']) ? $d['sai'] : array();
    $erros = array();
    $saiuFaixa = false;
    list($errosAnteriores, $totTrib, $mudouPercentual) = regressao_ajuste_percentual($anterior['erros'], $cfg);
    $aplicou = $mudouPercentual;
    foreach ($errosAnteriores as $erro) {
        if ($porNota && (in_array(array($erro['campo'], $erro['mensagem']), $sai, true) || regressao_erro_de_regra_retirada($erro))) {
            $aplicou = true;
            $saiuFaixa = $saiuFaixa || strpos($erro['mensagem'], 'fora da faixa') !== false;
        } else {
            $erros[] = $erro;
        }
    }
    if (isset($d['troca'])) {
        foreach ($erros as $i => $erro) {
            foreach ($d['troca'] as $troca) {
                if (array($erro['campo'], $erro['mensagem']) === $troca[0]) {
                    $erros[$i]['mensagem'] = $troca[1];
                    $aplicou = true;
                }
            }
        }
    }
    $corpo = json_decode($anterior['corpo'], true);
    if (isset($d['novo'])) {
        // A alíquota só existe no corpo da 1.1.0 quando ela a montou.
        if ($d['novo'][0] !== 'valores.aliquotaSimples' || isset($corpo['valores']['aliquotaSimples'])) {
            $novo = array('campo' => $d['novo'][0], 'mensagem' => $d['novo'][1]);
            $posicao = 0;
            foreach ($erros as $i => $erro) {
                $antes = ($d['novo'][0] === 'valores.valorServico') ? ($erro['campo'] === 'competencia')
                    : regressao_erro_antes_da_aliquota($erro['campo']);
                if ($antes) {
                    $posicao = $i + 1;
                }
            }
            array_splice($erros, $posicao, 0, array($novo));
            $aplicou = true;
        }
    }
    if ($aplicou && isset($d['corpo'])) {
        if (isset($d['corpo']['apagar'])) {
            unset($corpo[$d['corpo']['apagar'][0]][$d['corpo']['apagar'][1]]);
        }
        if (isset($d['corpo']['aliquota']) && $saiuFaixa) {
            $valores = array();
            foreach ($corpo['valores'] as $chave => $valor) {
                $valores[$chave] = $valor;
                if ($chave === 'issRetido') {
                    $valores['aliquotaSimples'] = $d['corpo']['aliquota'];
                }
            }
            $corpo['valores'] = $valores;
        }
    }
    if ($totTrib !== null) {
        $valores = array();
        foreach ($corpo['valores'] as $chave => $valor) {
            if ($chave === 'tribFed') {
                $valores['totTrib'] = $totTrib;
            }
            $valores[$chave] = $valor;
        }
        if (!isset($valores['totTrib'])) {
            $valores['totTrib'] = $totTrib;
        }
        $corpo['valores'] = $valores;
    }
    $saida = array('ok' => count($erros) === 0, 'idOperacao' => $anterior['idOperacao'], 'erros' => $erros,
        'corpo' => $aplicou ? lwnfse_json($corpo) : $anterior['corpo']);
    return array($saida, $aplicou);
}

function regressao_variante($nota, $cfg, $variante)
{
    $entrada = array_map('trim', explode(',', (string) lwnfse_cfg($cfg, 'LWNFSE_COLUNAS_V_TOT_TRIB', '')));
    foreach (array_merge(fixture_colunas_novas(), fixture_alias_novos()) as $coluna) {
        if (in_array($coluna, $entrada, true)) {
            continue; // entrada do formato vTotTrib da apiDetalhe
        }
        if ($variante === 'ausentes') {
            unset($nota[$coluna]);
        } else {
            $nota[$coluna] = ($variante === 'null') ? null : '';
        }
    }
    return $nota;
}

function regressao_confere($esperado, $r, $rotulo)
{
    confere_igual($esperado['ok'], $r['ok'], "$rotulo: ok");
    confere_igual($esperado['idOperacao'], $r['idOperacao'], "$rotulo: idOperacao");
    confere_igual($esperado['erros'], $r['erros'], "$rotulo: erros");
    confere_igual($esperado['corpo'], lwnfse_json($r['nota']), "$rotulo: corpo da requisição");
}

function regressao_fixture()
{
    $anterior = json_decode(ler_do_kit('tests/fixtures/requisicoes-1.1.0.json'), true);
    confere(is_array($anterior) && isset($anterior['casos']), 'fixture requisicoes-1.1.0.json ilegível');
    return $anterior['casos'];
}

function regressao_1_1_0($variante)
{
    $anterior = regressao_fixture();
    $casos = array_merge(fixture_casos(), fixture_casos_validacao_local());
    $esperados = array();
    foreach ($casos as $nome => $caso) {
        foreach (fixture_combinacoes_cfg() as $combo => $extra) {
            $esperados[] = $nome . '|' . $combo;
        }
    }
    foreach (fixture_notas_com_todas_as_colunas() as $nome => $caso) {
        $esperados[] = 'todas_as_colunas|' . $nome;
    }
    confere_igual($esperados, array_keys($anterior), 'casos da fixture 1.1.0 e de notas.php divergem');
    $mudaram = array();
    $combinacoesQueMudaram = array();
    foreach ($casos as $nome => $caso) {
        foreach (fixture_combinacoes_cfg() as $combo => $extra) {
            $cfg = array_merge($caso[1], $extra);
            $r = lwnfse_montar_nota(regressao_variante($caso[0], $cfg, $variante), $cfg);
            list($esperado, $mudou) = regressao_esperado($nome, $combo, $anterior[$nome . '|' . $combo], $cfg);
            regressao_confere($esperado, $r, "colunas $variante, $nome|$combo");
            if ($mudou && in_array($combo, regressao_combinacoes_que_mudam(), true)) {
                $combinacoesQueMudaram[$combo] = true;
            }
            if ($mudou && !in_array($combo, regressao_combinacoes_que_mudam(), true)) {
                $mudaram[$nome] = true;
            }
        }
    }
    // A lista é fechada nos dois sentidos: toda nota da lista muda em
    // alguma combinação, e só elas.
    $lista = array_keys(regressao_diferencas_esperadas());
    sort($lista);
    $mudaram = array_keys($mudaram);
    sort($mudaram);
    confere_igual($lista, $mudaram, 'notas que mudaram em relação à 1.1.0');
    $combinacoes = regressao_combinacoes_que_mudam();
    sort($combinacoes);
    $combinacoesQueMudaram = array_keys($combinacoesQueMudaram);
    sort($combinacoesQueMudaram);
    confere_igual($combinacoes, $combinacoesQueMudaram, 'combinações que mudaram em relação à 1.1.0');
}

function teste_regressao_1_1_0_colunas_opcionais_ausentes()
{
    regressao_1_1_0('ausentes');
}

function teste_regressao_1_1_0_colunas_opcionais_null()
{
    regressao_1_1_0('null');
}

function teste_regressao_1_1_0_colunas_opcionais_vazias()
{
    regressao_1_1_0('vazias');
}

// Notas com todas as colunas da nota preenchidas: nenhuma diferença.
function teste_regressao_1_1_0_todas_as_colunas()
{
    $anterior = regressao_fixture();
    foreach (fixture_notas_com_todas_as_colunas() as $nome => $caso) {
        regressao_confere($anterior['todas_as_colunas|' . $nome], lwnfse_montar_nota($caso[0], $caso[1]),
            "todas as colunas, $nome");
    }
}

// A lista fechada só tem as duas categorias, cada nota dela está nas notas
// de validação local da fixture, e nenhuma nota de fixture_casos() muda.
function teste_regressao_lista_fechada_de_diferencas()
{
    $casos = fixture_casos_validacao_local();
    foreach (regressao_diferencas_esperadas() as $nome => $d) {
        confere(isset($casos[$nome]), "$nome não é nota da fixture");
        confere(in_array($d['categoria'], array('a', 'b'), true), "$nome fora das categorias (a) e (b)");
    }
    foreach (fixture_casos() as $nome => $caso) {
        confere(!array_key_exists($nome, regressao_diferencas_esperadas()), "$nome não pode mudar");
    }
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
