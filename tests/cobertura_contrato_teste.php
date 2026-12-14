<?php
// T1 — Cobertura do contrato: todo campo da nota do contrato tem fonte no
// mapa do kit e aparece, com o tipo JSON certo, em algum corpo montado.
//
// A lista de campos é a cópia guardada em fixtures/contrato-nota-v*.json,
// saída de tools/campos_do_contrato.php sobre o contrato da API. O
// contrato inteiro nunca entra no repositório.

require_once dirname(__DIR__) . '/tools/colunas_do_ddl.php';

// Caminho da cópia do contrato guardada no kit (uma só).
function cobertura_arquivo_da_copia()
{
    $copias = glob(raiz_do_kit() . '/tests/fixtures/contrato-nota-v*.json');
    confere(count($copias) === 1, 'deve haver exatamente uma cópia do contrato em tests/fixtures');
    return 'tests/fixtures/' . basename($copias[0]);
}

function cobertura_copia()
{
    $copia = json_decode(ler_do_kit(cobertura_arquivo_da_copia()), true);
    confere(is_array($copia) && isset($copia['versao'], $copia['campos']) && is_array($copia['campos']),
        'cópia do contrato ilegível');
    return $copia;
}

// Campos-folha de um corpo montado: caminho => tipo JSON.
function cobertura_folhas($dados, $prefixo, &$folhas)
{
    foreach ($dados as $chave => $valor) {
        $caminho = ($prefixo === '') ? $chave : $prefixo . '.' . $chave;
        if (is_array($valor)) {
            cobertura_folhas($valor, $caminho, $folhas);
        } elseif (is_bool($valor)) {
            $folhas[$caminho] = 'boolean';
        } elseif (is_int($valor) || is_float($valor)) {
            $folhas[$caminho] = 'number';
        } elseif (is_string($valor)) {
            $folhas[$caminho] = 'string';
        } else {
            $folhas[$caminho] = 'outro';
        }
    }
}

// Confere a cobertura com um mapa e um conjunto de notas dados; devolve a
// lista de falhas (vazia = coberto). Separado para o teste de mutação.
function cobertura_falhas($mapa, $notas)
{
    $copia = cobertura_copia();
    $falhas = array();
    foreach ($copia['campos'] as $campo => $tipo) {
        if (!isset($mapa[$campo])) {
            $falhas[] = "(a) campo do contrato sem entrada no mapa: $campo";
        } elseif ($mapa[$campo]['json'] !== $tipo) {
            $falhas[] = "(a) tipo do mapa diferente do contrato em $campo";
        }
    }
    foreach ($mapa as $campo => $def) {
        if (!isset($copia['campos'][$campo])) {
            $falhas[] = "(b) campo do mapa que o contrato não tem: $campo";
        }
    }
    $doDdl = colunas_do_ddl(ler_do_kit('banco/lwnfse_core.sql'));
    foreach ($mapa as $campo => $def) {
        foreach ($def['colunas'] as $coluna) {
            if (!in_array($coluna, $doDdl, true)) {
                $falhas[] = "(c) coluna ou alias do mapa fora do DDL: $coluna ($campo)";
            }
        }
    }
    $vistos = array();
    foreach ($notas as $nome => $caso) {
        $r = lwnfse_montar_nota($caso[0], $caso[1]);
        if (!$r['ok']) {
            $falhas[] = "(d) nota de cobertura $nome recusada: " . json_encode($r['erros'], JSON_UNESCAPED_UNICODE);
            continue;
        }
        $folhas = array();
        cobertura_folhas($r['nota'], '', $folhas);
        foreach ($folhas as $caminho => $tipo) {
            if (!isset($copia['campos'][$caminho])) {
                $falhas[] = "(d) corpo de $nome com campo fora do contrato: $caminho";
            } elseif ($copia['campos'][$caminho] !== $tipo) {
                $falhas[] = "(d) corpo de $nome com tipo $tipo em $caminho (contrato: " . $copia['campos'][$caminho] . ')';
            }
            $vistos[$caminho] = true;
        }
    }
    foreach ($copia['campos'] as $campo => $tipo) {
        if (!isset($vistos[$campo])) {
            $falhas[] = "(d) campo do contrato que nenhum corpo montado levou: $campo";
        }
    }
    return $falhas;
}

function teste_cobertura_copia_do_contrato()
{
    $copia = cobertura_copia();
    confere_igual('tests/fixtures/contrato-nota-v' . $copia['versao'] . '.json', cobertura_arquivo_da_copia(),
        'nome do arquivo da cópia e versão do contrato');
    // A cópia é a do contrato da versão em que o kit foi conferido de ponta a
    // ponta (api-maxima-testada): só assim a vigilância compara os campos da
    // nota quando essa versão é publicada.
    confere_igual(ltrim(manifesto('api-maxima-testada'), 'v'), $copia['versao'],
        'cópia do contrato da API máxima testada do manifesto');
    confere_igual(60, count($copia['campos']), 'campos-folha da nota na cópia do contrato');
    confere(!isset($copia['campos']['notas']) && !isset($copia['openapi']), 'a cópia guarda só os campos da nota');
}

function teste_cobertura_do_contrato_pelo_kit()
{
    $falhas = cobertura_falhas(lwnfse_mapa_campos(), fixture_notas_com_todas_as_colunas());
    confere($falhas === array(), "cobertura do contrato:\n      " . implode("\n      ", $falhas));
}

function teste_cobertura_mutacoes_reprovam()
{
    $notas = fixture_notas_com_todas_as_colunas();
    $mapa = lwnfse_mapa_campos();
    $sem = $mapa;
    unset($sem['valores.tribFed.vRetCP']);
    confere(cobertura_falhas($sem, $notas) !== array(), 'mapa sem uma entrada deveria reprovar');
    $tipo = $mapa;
    $tipo['valores.tribFed.vRetCP']['json'] = 'number';
    confere(cobertura_falhas($tipo, $notas) !== array(), 'tipo errado no mapa deveria reprovar');
    $extra = $mapa;
    $extra['valores.campoInventado'] = array('json' => 'string', 'colunas' => array());
    confere(cobertura_falhas($extra, $notas) !== array(), 'campo a mais no mapa deveria reprovar');
    $fora = $mapa;
    $fora['valores.tribFed.vRetCP']['colunas'] = array('nfsvretcpx');
    confere(cobertura_falhas($fora, $notas) !== array(), 'coluna fora do DDL deveria reprovar');
    // Nota sem a coluna: o campo não aparece em nenhum corpo.
    foreach ($notas as $nome => $caso) {
        unset($notas[$nome][0]['nfsvretcp']);
    }
    confere(cobertura_falhas($mapa, $notas) !== array(), 'campo sem corpo montado deveria reprovar');
}

function teste_cobertura_decimal_vai_como_texto()
{
    // Decimal enviado como número (float) reprovaria o tipo; aqui o corpo
    // leva exatamente o texto lido.
    $notas = fixture_notas_com_todas_as_colunas();
    $r = lwnfse_montar_nota($notas['imune_ptottribsn'][0], $notas['imune_ptottribsn'][1]);
    confere_igual('1500.00', $r['nota']['valores']['tribFed']['piscofins']['vBCPisCofins'], 'vBCPisCofins como lido');
    confere_igual('0.00', $r['nota']['valores']['tribFed']['vRetCP'], 'vRetCP como lido');
    confere(strpos(lwnfse_json($r['nota']), '"vRetCP":"0.00"') !== false, 'decimal como texto no JSON');
}

// A API mínima do manifesto ainda responde 503 TABELAS_OFICIAIS_INDISPONIVEIS
// quando as tabelas oficiais da NFS-e não estão carregadas; o contrato da
// versão máxima testada deixou de listar essa resposta. Enquanto a API
// mínima a devolver, o kit mantém o tratamento: não repete na hora (espera
// o Retry-After) e avisa que o mesmo lote pode ser reenviado.
function teste_cobertura_resposta_tabelas_oficiais_indisponiveis_mantida()
{
    confere(in_array('TABELAS_OFICIAIS_INDISPONIVEIS', lwnfse_codigos_retry_after(), true),
        'TABELAS_OFICIAIS_INDISPONIVEIS fora dos códigos que esperam o Retry-After');
    $resposta = array('ok' => false, 'status' => 503, 'rede' => false, 'codigo' => 'TABELAS_OFICIAIS_INDISPONIVEIS');
    confere(lwnfse_transitoria($resposta) === false, '503 das tabelas oficiais não deve ser repetido na hora');
    $resposta['codigo'] = null;
    confere(lwnfse_transitoria($resposta) === true, '503 sem código continua transitório (controle)');
    $biblioteca = ler_do_kit('biblioteca/lwNFSE_core.php');
    confere(strpos($biblioteca, "\$r['codigo'] === 'TABELAS_OFICIAIS_INDISPONIVEIS'") !== false,
        'envio do lote sem o tratamento de TABELAS_OFICIAIS_INDISPONIVEIS');
    confere(strpos($biblioteca, 'Repita o mesmo lote em') !== false,
        'mensagem de reenvio do mesmo lote ausente');
}
