<?php
// lwNFSE_core.php — biblioteca interna ScriptCase do kit de integração
// LideraNota (NFS-e Nacional).
//
// Kit 1.1.0. A versão é a mesma em todas as peças do kit e está declarada
// no MANIFESTO.md; lwnfse_versao() devolve kit-<versão>-core.
//
// EDIÇÃO "core": a biblioteca completa MENOS o envio de nota por e-mail
// (sem enviarNotaFiscalPorEmailNacional, sem integração com provedor de
// e-mail, sem envio automático na autorização). O sufixo -core de
// lwnfse_versao() deixa claro qual cópia está no ar.
//
// PHP 7.1+, ext-curl, ext-json. Sem classes e sem exceptions: toda função
// devolve array. Padrão de retorno das funções de transporte:
//
//   array('ok'=>bool, 'status'=>int|null, 'codigo'=>string|null,
//         'mensagem'=>string, 'campos'=>array, 'rede'=>bool,
//         'retryafter'=>string|null, 'dados'=>array, 'corpo'=>string)
//
// Entradas públicas:
//   emitirNotaFiscalNacional($ids, $cfg)
//   sincronizarNotaFiscalNacional($ids, $cfg)      <- obrigatória
//   aplicarWebhookNotaFiscalNacional($corpo, $cfg, $token)
//   baixarDocumentosNotaFiscalNacional($ids, $cfg)
//   cancelarNotaFiscalNacional($ids, $motivo, $cfg)
//   getNotaPDFNacional($notaId, $cfg)
//   lwnfse_fonte_dados_fiscais_da_nota($nota)       <- leitura informativa
//
// Chaves opcionais de $cfg (apiDetalhe). TODAS nascem DESLIGADAS: sem
// elas, uma instalação existente envia exatamente a mesma requisição.
//   LWNFSE_EXIGIR_TOMADOR_ENDERECO  exige tomador com endereço em TODA nota
//   LWNFSE_EXIGIR_NBS               exige codigoNbs de 9 dígitos na nota
//   LWNFSE_SERVICOS_PERMITIDOS      lista branca de codigoTributacaoNacional
//   LWNFSE_COLUNA_RETENCAO          coluna de ISS retido (padrão nfsiss_retido)
//   LWNFSE_COLUNA_PAIS              coluna do país do tomador (padrão pespais)
//   LWNFSE_PAISES_NACIONAIS         grafias que contam como Brasil
//   LWNFSE_TIMEZONE                 fuso das colunas de data do sistema;
//                                   vazio = NOW() do MySQL
//
// Dados fiscais do prestador na nota (contrato v0.15.0), também DESLIGADOS
// por padrão. Ligados, prevalecem sobre o cadastro do prestador na
// LideraNota só para a nota enviada (ver lwnfse_dados_fiscais_da_nota):
//   LWNFSE_ENVIAR_REG_AP_TRIB_SN  1 = envia emitente.regApTribSN com o valor
//                                 de LWNFSE_REG_AP_TRIB_SN (1, 2 ou 3)
//   LWNFSE_ENVIAR_IM              sim = envia emitente.enviarInscricaoMunicipal
//                                 true (+ LWNFSE_INSCRICAO_MUNICIPAL, se
//                                 preenchida); nao = envia false
//   LWNFSE_IBSCBS_ENVIAR          sim / nao = envia ibsCbs.enviar true / false
//   LWNFSE_TOT_TRIB_FORMATO       pTotTribSN | pTotTrib | vTotTrib: envia
//                                 valores.totTrib num só formato (vazio
//                                 ou 0 = desligada)
//     LWNFSE_P_TOT_TRIB_SN          percentual do Simples (ex.: 6.00)
//     LWNFSE_P_TOT_TRIB_FED/EST/MUN percentuais federal, estadual, municipal
//     LWNFSE_COLUNAS_V_TOT_TRIB     três colunas da nota, em reais, separadas
//                                   por vírgula: federal,estadual,municipal
//
// Campos da nota por coluna: todo campo da nota do contrato (exceto
// idOperacao, derivado de nfsid) pode vir de uma coluna OPCIONAL, de nome
// fixo, da notafiscal_vw (ver lwnfse_mapa_campos e a seção 6.2). Coluna
// ausente, NULL ou vazia = nada muda; preenchida, prevalece sobre a
// apiDetalhe só naquela nota. A biblioteca nunca grava essas colunas.
//
// REGRAS DO SCRIPTCASE QUE ESTA BIBLIOTECA SEGUE (ver RESTRICOES-SCRIPTCASE.md):
// - Nenhuma variável pode ter nome de coluna. O ScriptCase reescreve QUALQUER
//   variável cujo nome seja igual a um campo da aplicação ($nfsid vira
//   $this->nfsid), e de forma incompleta. Por isso $lwnfsid e $lwpesid.
// - sc_exec_sql com UM argumento e em comando próprio: a macro expande para
//   um BLOCO de comandos, então não pode aparecer em expressão, não pode ter
//   vírgula dentro dos parênteses e não aceita variável como nome de conexão.
//   As regras estão em lwnfse_db_executar(), com o erro que cada uma produz.
//
// Coluna opcional na tabela de notas: nfslwocorridoem CHAR(26), o ocorridoEm
// do último evento de webhook aplicado. Sem ela a ordenação cai na posição
// do status.
//
// A emissão é assíncrona e em lote: emitirNotaFiscalNacional() envia todas
// as notas numa requisição e recebe 202 só com a CONFIRMAÇÃO DE RECEPÇÃO. A
// autorização chega depois, por webhook ou por sincronizarNotaFiscalNacional().

// =====================================================================
// 1. CONFIGURAÇÃO
// =====================================================================

// ===================================================================
// 0. DEPURAÇÃO
// Ligue com lwnfse_debug(true) no botão, ANTES de chamar as entradas.
// Usa echo/print_r direto: não depende de lwprint nem de introspecção.
// ===================================================================

function lwnfse_debug($ligar = null)
{
    static $ligado = false;
    if ($ligar !== null) {
        $ligado = (bool) $ligar;
    }
    return $ligado;
}

function lwnfse_log($rotulo, $valor = '__sem_valor__')
{
    if (!lwnfse_debug()) {
        return;
    }
    echo '<div style="font:12px/1.5 monospace;border-left:3px solid #c62828;'
       . 'background:#fafafa;margin:3px 0;padding:3px 8px">'
       . '<b>LideraNota &rsaquo; ' . htmlspecialchars((string) $rotulo) . '</b>';
    if ($valor !== '__sem_valor__') {
        echo '<pre style="margin:2px 0;white-space:pre-wrap">'
           . htmlspecialchars(print_r($valor, true)) . '</pre>';
    }
    echo '</div>';
}

// Nome da entrada publica de emissao, usado nas mensagens ao operador.
// Existe para a mensagem nunca apontar um nome que ja foi renomeado.
function lwnfse_entrada_registro()
{
    return 'emitirNotaFiscalNacional';
}

// Marcador da revisão carregada. Sirva-se dele para confirmar qual cópia da
// biblioteca o ScriptCase está realmente executando: aplicação gerada antes
// de uma alteração continua rodando o snapshot antigo da biblioteca.
function lwnfse_versao()
{
    return 'kit-1.1.0-core';
}

// Id da API na tabela `api` cujos parâmetros ficam em `apiDetalhe`.
// Ajuste se o cadastro da API LideraNota receber outro id.
function lwnfse_api_id()
{
    return 5;
}

// Carrega os parâmetros da API LideraNota de apiDetalhe em array chave => valor.
function lwnfse_carregar_config($lwapiId = null)
{
    $lwapiId = ($lwapiId === null) ? lwnfse_api_id() : (int) $lwapiId;
    $sql = "SELECT apdparametro, apdvalor FROM apiDetalhe WHERE apd_apiid = " . (int) $lwapiId;
    $cfg = array();
    foreach (lwnfse_db_consultar($sql) as $linha) {
        if (isset($linha['apdparametro'])) {
            $cfg[$linha['apdparametro']] = isset($linha['apdvalor']) ? $linha['apdvalor'] : null;
        }
    }
    return $cfg;
}

// Guarda a configuração em uso nesta requisição.
//
// Existe para lwnfse_agora() enxergar LWNFSE_TIMEZONE sem receber $cfg
// por parâmetro: lwnfse_gravar_resultado()
// é chamada uma vez por nota e recarregar apiDetalhe ali custaria um SELECT
// por nota num lote de 500.
function lwnfse_cfg_atual($cfg = null)
{
    static $atual = null;
    if (is_array($cfg) && $cfg) {
        $atual = $cfg;
    }
    return $atual;
}

// Devolve $cfg, carregando de apiDetalhe quando o botão não passar nada.
function lwnfse_config($cfg)
{
    $cfg = (is_array($cfg) && $cfg) ? $cfg : lwnfse_carregar_config();
    lwnfse_cfg_atual($cfg);
    return $cfg;
}

// Expressão SQL do instante atual para as colunas de data do sistema
// (nfsdatahoraevento, nfsdtcancelamento).
//
// LWNFSE_TIMEZONE vazio  -> 'NOW()', exatamente como sempre foi.
// LWNFSE_TIMEZONE setado -> literal calculado no PHP com esse fuso EXPLÍCITO.
//
// O literal existe por causa de banco gravado em UTC. Nele o
// NOW() do MySQL devolve UTC e a hora do evento sai três horas à frente da
// hora local. Dá para corrigir com SET time_zone na sessão da conexão, mas
// isso só vale enquanto a biblioteca escrever por ESSA conexão e o SET tiver
// rodado antes — duas condições que não se verificam sozinhas, e cuja falha
// é silenciosa: ninguém percebe uma data errada, ela só fica errada.
// Calculando no PHP, o valor independe de conexão, de sessão e da ordem das
// chamadas.
//
// O fuso é lido da configuração e aplicado com DateTimeZone, não por
// date_default_timezone_set(): a blank do webhook é chamada por servidor e
// pode não passar pelo bootstrap que ajusta o fuso padrão do PHP.
//
// NÃO VALE PARA nfslwocorridoem. Essa coluna guarda o ocorridoEm do evento
// em UTC, normalizado por lwnfse_instante(), e é comparada com o ocorridoEm
// dos eventos seguintes. Gravar local ali quebraria a ordenação de webhook e
// ainda misturaria fusos com o que já está gravado.
function lwnfse_agora()
{
    $cfg = lwnfse_cfg_atual();
    $tz = ($cfg === null) ? '' : (string) lwnfse_cfg($cfg, 'LWNFSE_TIMEZONE', '');
    if ($tz === '') {
        return 'NOW()';
    }
    try {
        $d = new DateTime('now', new DateTimeZone($tz));
    } catch (Exception $e) {
        // Fuso inválido na apiDetalhe: volta ao NOW() em vez de gravar uma
        // data errada em silêncio.
        lwnfse_log('agora: LWNFSE_TIMEZONE inválido, usando NOW()', $tz);
        return 'NOW()';
    }
    return "'" . $d->format('Y-m-d H:i:s') . "'";
}

// Lê um parâmetro de $cfg pelo nome exato do apiDetalhe (sem diferenciar caixa).
function lwnfse_cfg($cfg, $parametro, $padrao = null)
{
    if (!is_array($cfg)) {
        return $padrao;
    }
    if (isset($cfg[$parametro]) && $cfg[$parametro] !== '' && $cfg[$parametro] !== null) {
        return $cfg[$parametro];
    }
    foreach ($cfg as $nome => $valor) {
        if ($valor !== '' && $valor !== null && strcasecmp($nome, $parametro) === 0) {
            return $valor;
        }
    }
    return $padrao;
}

// LWNFSE_AMBIENTE = 'producao' liga o ambiente de produção.
function lwnfse_producao($cfg)
{
    return strcasecmp((string) lwnfse_cfg($cfg, 'LWNFSE_AMBIENTE', 'homologacao'), 'producao') === 0;
}

// URL base com /v1, conforme o ambiente.
function lwnfse_url_base($cfg)
{
    $chave = lwnfse_producao($cfg) ? 'LWNFSE_URL_BASE' : 'LWNFSE_URL_BASE_HOMOLOGACAO';
    return rtrim((string) lwnfse_cfg($cfg, $chave, ''), '/');
}

// Token de API do ambiente em uso. LWNFSE_TOKEN_WEBHOOK é do receptor, não daqui.
function lwnfse_token($cfg)
{
    $chave = lwnfse_producao($cfg) ? 'LWNFSE_TOKEN_API' : 'LWNFSE_TOKEN_API_HOMOLOGACAO';
    return (string) lwnfse_cfg($cfg, $chave, '');
}

// De-para entre o status da API LideraNota e o vocabulário de nfsstatus já usado pelo
// sistema (a aplicação de consulta filtra por 'Autorizado' e 'Cancelada').
// O status cru da API LideraNota vai para nfslwstatus. Sobrescrevível em
// $cfg['LWNFSEStatusMap'].
function lwnfse_status_sistema($statusApi, $cfg = null)
{
    $mapa = array(
        // Vocabulário já usado por atualizarNotaFiscalDB(), para a aplicação
        // de consulta continuar filtrando e colorindo como antes.
        'recebida' => 'Em processamento',
        'pronta' => 'Em processamento',
        'enviada' => 'Em processamento',
        'autorizada' => 'Autorizado',
        'rejeitada' => 'Erro',
        'pendente_intervencao' => 'Conferir retorno',
        'cancelamento_solicitado' => 'Cancelamento solicitado',
        'cancelada' => 'Cancelado',
        // Desfecho da nota ORIGINAL de uma substituição: a substituta foi
        // autorizada e a Sefin cancelou a original por substituição.
        'substituida' => 'Substituído',
    );
    $custom = lwnfse_cfg($cfg, 'LWNFSE_STATUS_MAP', null);
    if (is_array($custom)) {
        $mapa = array_merge($mapa, $custom);
    }
    $statusApi = (string) $statusApi;
    if (isset($mapa[$statusApi])) {
        return $mapa[$statusApi];
    }
    // Status que a biblioteca não conhece vira 'Conferir retorno', não
    // 'Em processamento': um desfecho novo da API ficaria escondido atrás de
    // um status que o operador lê como "ainda rodando".
    lwnfse_log('status desconhecido da API LideraNota', $statusApi);
    return 'Conferir retorno';
}

// =====================================================================
// 2. ACESSO AO BANCO
//
// Usa lw_lookup() (devolve linhas ASSOCIATIVAS) e sc_exec_sql(), as macros
// usuais de um projeto ScriptCase. Se as macros não expandirem dentro da biblioteca, é só
// aqui que se mexe.
// =====================================================================

function lwnfse_db_consultar($sql)
{
    $linhas = lw_lookup($sql);
    return is_array($linhas) ? $linhas : array();
}

// Guarda toda SQL de escrita emitida nesta requisição.
// Chame sem argumento para ler a lista; 'limpar' esvazia.
//
// Existe porque sc_exec_sql() é MACRO do ScriptCase: dependendo da versão ela
// não é expandida dentro de biblioteca interna e a gravação some sem erro
// nenhum. Com o log, o botão reexecuta as mesmas SQLs no escopo da aplicação,
// onde a macro expande. Os UPDATEs são idempotentes: rodar duas vezes não faz
// mal, o segundo só reescreve os mesmos valores.
function lwnfse_sql_log($sql = null)
{
    static $log = array();
    if ($sql === 'limpar') {
        $log = array();
        return $log;
    }
    if ($sql !== null) {
        $log[] = $sql;
    }
    return $log;
}

function lwnfse_db_executar($sql)
{
    lwnfse_sql_log($sql);
    lwnfse_log('db_executar: SQL', $sql);
    // REGRA DA MACRO — esta linha tem UMA forma possível. Não mexer.
    //
    //     sc_exec_sql($sql);
    //
    // sc_exec_sql é MACRO: o ScriptCase a substitui, ANTES de compilar, por
    // um BLOCO de comandos ($nm_select = ..., $this->Db->Execute(...),
    // tratamento de erro, $rf->Close()). Daí as três proibições, cada uma
    // custou um arquivo gerado que não compila:
    //
    // 1. Bloco não é expressão. Em ternário ou do lado direito de uma
    //    atribuição, os comandos entram no meio da expressão.
    //       $r = ($c === null) ? sc_exec_sql($sql) : ...
    //       -> Unclosed '{' ... does not match ')'      (2026-11-05.1)
    //
    // 2. O parser separa argumentos por vírgula, sem entender aspas nem
    //    parênteses aninhados. Qualquer vírgula dentro dos parênteses da
    //    macro vira separador falso, inclusive dentro de string.
    //       sc_exec_sql("UPDATE t SET a = 'erro, grave' WHERE ...")
    //
    // 3. O segundo argumento, o nome da conexão, precisa ser LITERAL. Com
    //    variável o parser não o reconhece como conexão: concatena os dois
    //    argumentos no primeiro e deixa sc_sql_ult_conexao vazio.
    //       sc_exec_sql($sql, $conexao)
    //       -> $nm_select = $sql, $conexao;
    //       -> syntax error, unexpected token ","        (2026-11-05.2)
    //
    // Foi a regra 3 que matou o LWNFSE_CONEXAO: conexão por configuração é
    // incompatível com a macro. A biblioteca escreve pela conexão padrão da
    // aplicação. Se o projeto tiver várias e a padrão apontar para o banco
    // errado, isso se resolve nas propriedades da aplicação no ScriptCase,
    // não aqui. O fuso não depende mais disso: desde a 2026-11-05.1 as
    // datas do sistema são literais calculados no PHP (lwnfse_agora).
    sc_exec_sql($sql);

    // A macro não devolve valor: o bloco expandido termina em $rf->Close().
    // O antigo $r = sc_exec_sql($sql) nunca guardou resultado de banco —
    // guardava a própria SQL, porque a expansão começa com $nm_select = $sql.
    // Nenhum chamador depende deste retorno; erro de banco o ScriptCase
    // trata dentro do bloco expandido.
    lwnfse_log('db_executar: executada');
    return true;
}

// Escapa texto para SQL. Devolve JÁ com as aspas simples, ou NULL.
function lwnfse_sql($valor)
{
    if ($valor === null || $valor === '') {
        return 'NULL';
    }
    $valor = str_replace(array('\\', "'"), array('\\\\', "\\'"), (string) $valor);
    $valor = str_replace(array("\0", "\r"), '', $valor);
    return "'" . $valor . "'";
}

// Normaliza $ids para uma lista de inteiros. Aceita tanto o array quanto a
// string "1,2,3" que um botão Run costuma montar.
function lwnfse_ids($ids)
{
    if (!is_array($ids)) {
        $ids = preg_split('/[^0-9]+/', (string) $ids, -1, PREG_SPLIT_NO_EMPTY);
    }
    $limpos = array();
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0 && !in_array($id, $limpos, true)) {
            $limpos[] = $id;
        }
    }
    return $limpos;
}

// =====================================================================
// 3. TRANSPORTE
// =====================================================================

function lwnfse_ok($dados = array(), $corpo = '', $status = 200)
{
    return array('ok' => true, 'status' => $status, 'codigo' => null, 'mensagem' => '',
        'campos' => array(), 'rede' => false, 'retryafter' => null,
        'dados' => $dados, 'corpo' => $corpo);
}

function lwnfse_falha($mensagem, $status = null, $codigo = null, $campos = array(), $rede = false, $retryAfter = null, $corpo = '')
{
    return array('ok' => false, 'status' => $status, 'codigo' => $codigo, 'mensagem' => $mensagem,
        'campos' => is_array($campos) ? $campos : array(), 'rede' => (bool) $rede,
        'retryafter' => $retryAfter, 'dados' => array(), 'corpo' => $corpo);
}

// true quando repetir a MESMA chamada mais tarde é seguro (rede, timeout, TLS, 5xx).
//
// Exceção: códigos que vêm com Retry-After de minutos. Repetir em 3 e 6
// segundos não resolve e ainda queima requisições do limite por minuto —
// a repetição tem de ser em OUTRA execução, depois do prazo.
function lwnfse_transitoria($r)
{
    if (!empty($r['ok'])) {
        return false;
    }
    if (isset($r['codigo']) && in_array($r['codigo'], lwnfse_codigos_retry_after(), true)) {
        return false;
    }
    return !empty($r['rede']) || (isset($r['status']) && $r['status'] !== null && $r['status'] >= 500);
}

// Códigos cuja repetição espera o Retry-After, fora desta execução.
function lwnfse_codigos_retry_after()
{
    return array(
        // Tabelas oficiais da NFS-e ainda não carregadas na API LideraNota. Nenhuma
        // nota do lote foi gravada; Retry-After costuma vir com 300.
        'TABELAS_OFICIAIS_INDISPONIVEIS',
        'LIMITE_REQUISICOES_EXCEDIDO',
        'DANFSE_INDISPONIVEL_TEMPORARIAMENTE',
    );
}

// JSON com serialize_precision = -1: valor em reais sai 150.25, nunca
// 150.25000000000001 (a API LideraNota recusa mais de 2 casas e não arredonda).
function lwnfse_json($dados)
{
    $anterior = ini_get('serialize_precision');
    ini_set('serialize_precision', '-1');
    $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ini_set('serialize_precision', $anterior);
    return $json; // false em falha; quem chama verifica
}

// Requisição HTTP genérica, para a
// particularidade do ScriptCase com as constantes do curl ficar num lugar só.
//
// Devolve array('rede'=>bool, 'erro'=>string, 'status'=>int, 'corpo'=>string,
//               'retryafter'=>string|null).
function lwnfse_http($url, $metodo, $cabecalhos = array(), $corpoJson = null, $timeoutSegundos = 60)
{
    $retryAfter = null;
    $ch = curl_init($url);

    // Uma chamada curl_setopt() por opção, em vez de curl_setopt_array().
    // No ScriptCase a constante CURLOPT_* usada como CHAVE DE ARRAY falha;
    // como ARGUMENTO de função funciona normalmente.
    // Evita também os inteiros mágicos (10015, 10023).
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $metodo);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // nunca levar o token para outro endereço
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSegundos);
    curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $cabecalhos);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($recurso, $linha) use (&$retryAfter) {
        if (stripos($linha, 'retry-after:') === 0) {
            $retryAfter = trim(substr($linha, strlen('retry-after:')));
        }
        return strlen($linha);
    });
    if ($corpoJson !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $corpoJson);
    }

    $corpo = curl_exec($ch);
    if ($corpo === false) {
        // curl_error não traz cabeçalhos: a chave de API não vai para o log.
        $erro = curl_error($ch);
        curl_close($ch);
        return array('rede' => true, 'erro' => $erro, 'status' => null,
            'corpo' => '', 'retryafter' => $retryAfter);
    }
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return array('rede' => false, 'erro' => '', 'status' => $status,
        'corpo' => $corpo, 'retryafter' => $retryAfter);
}

// Chama a API. $caminho relativo à base (ex.: '/lotes'); $corpoJson já em JSON.
//
// A verificação de TLS fica LIGADA (nunca SSL_VERIFYPEER/VERIFYHOST = 0).
// O token de API trafega neste cabeçalho: sem verificação, um
// man-in-the-middle o captura.
function lwnfse_chamar($cfg, $metodo, $caminho, $corpoJson = null, $timeoutSegundos = 60)
{
    $base = lwnfse_url_base($cfg);
    if ($base === '') {
        return lwnfse_falha('Configuração ausente: URL base da API LideraNota para o ambiente em uso.');
    }
    if (stripos($base, 'https://') !== 0) {
        return lwnfse_falha('A URL base da API LideraNota deve usar https://.');
    }
    $token = lwnfse_token($cfg);
    if ($token === '') {
        return lwnfse_falha('Configuração ausente: token da API LideraNota.');
    }

    $cabecalhos = array('Authorization: Bearer ' . $token);
    if ($corpoJson !== null) {
        $cabecalhos[] = 'Content-Type: application/json';
    }

    $http = lwnfse_http($base . $caminho, $metodo, $cabecalhos, $corpoJson, $timeoutSegundos);
    $retryAfter = $http['retryafter'];
    if ($http['rede']) {
        return lwnfse_falha('Falha de rede ao chamar a API LideraNota (' . $metodo . ' ' . $caminho . '): '
            . $http['erro'], null, null, array(), true);
    }
    $corpo = $http['corpo'];
    $status = $http['status'];

    if ($status < 200 || $status > 299) {
        $erro = json_decode($corpo, true);
        if (is_array($erro) && isset($erro['codigo'], $erro['mensagem'])) {
            $campos = (isset($erro['campos']) && is_array($erro['campos'])) ? $erro['campos'] : array();
            return lwnfse_falha('API LideraNota HTTP ' . $status . ' ' . $erro['codigo'] . ': ' . $erro['mensagem'],
                $status, $erro['codigo'], $campos, false, $retryAfter, $corpo);
        }
        return lwnfse_falha('API LideraNota HTTP ' . $status . ' sem corpo de erro em ' . $metodo . ' ' . $caminho,
            $status, null, array(), false, $retryAfter, $corpo);
    }

    $dados = json_decode($corpo, true);
    return lwnfse_ok(is_array($dados) ? $dados : array(), $corpo, $status);
}

// Repete enquanto o erro for transitório. Não repete 4xx (inclusive 429).
function lwnfse_chamar_com_retentativa($cfg, $metodo, $caminho, $corpoJson = null, $timeoutSegundos = 60)
{
    $tentativas = (int) lwnfse_cfg($cfg, 'LWNFSE_TENTATIVAS', 3);
    if ($tentativas < 1) {
        $tentativas = 1;
    }
    $espera = (int) lwnfse_cfg($cfg, 'LWNFSE_ESPERA_SEGUNDOS', 3);
    for ($i = 1; ; $i++) {
        $r = lwnfse_chamar($cfg, $metodo, $caminho, $corpoJson, $timeoutSegundos);
        if ($r['ok'] || $i >= $tentativas || !lwnfse_transitoria($r)) {
            return $r;
        }
        sleep($espera * $i);
    }
}

// =====================================================================
// 4. SANEAMENTO
// =====================================================================

function lwnfse_digitos($valor)
{
    return preg_replace('/\D+/', '', (string) $valor);
}

// Garante UTF-8 válido: json_encode falha com Latin-1 cru.
function lwnfse_utf8($texto)
{
    $texto = (string) $texto;
    if ($texto === '' || preg_match('//u', $texto)) {
        return $texto;
    }
    return function_exists('mb_convert_encoding')
        ? mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1')
        : utf8_encode($texto);
}

// Corta por caracteres, não por bytes.
function lwnfse_cortar($texto, $max)
{
    if ($max <= 0) {
        return $texto;
    }
    return function_exists('mb_substr') ? mb_substr($texto, 0, $max, 'UTF-8') : substr($texto, 0, $max);
}

// Campos com restrição de leiaute (tomador.endereco.*, informacoesComplementares
// e motivo de cancelamento): só U+0020..U+00FF, sem tabulação nem quebra de
// linha. A API LideraNota NÃO troca caractere — travessão, aspas curvas ou emoji
// recusam a nota, então a troca é feita aqui.
function lwnfse_texto_latin1($texto, $max = 0)
{
    $texto = lwnfse_utf8($texto);
    if ($texto === '') {
        return '';
    }
    $trocas = array(
        "\xE2\x80\x94" => '-',   "\xE2\x80\x93" => '-',    // — –
        "\xE2\x80\x9C" => '"',   "\xE2\x80\x9D" => '"',    // " "
        "\xE2\x80\x98" => "'",   "\xE2\x80\x99" => "'",    // ' '
        "\xE2\x80\xA6" => '...', "\xC2\xA0"     => ' ',    // … nbsp
        "\xE2\x80\xA2" => '-',   "\xE2\x82\xAC" => 'EUR',  // • €
    );
    $texto = strtr($texto, $trocas);
    $texto = lwnfse_preg('/[\t\r\n]+/u', ' ', $texto);
    $texto = lwnfse_preg('/[^\x{0020}-\x{00FF}]/u', '', $texto);
    $texto = lwnfse_preg('/ {2,}/', ' ', $texto);
    $texto = trim($texto);
    return $max > 0 ? trim(lwnfse_cortar($texto, $max)) : $texto;
}

// preg_replace que nunca apaga o texto por engano: em erro de compilação do
// padrão ou subject inválido ele devolve null, e null viraria string vazia
// sem aviso nenhum. Aqui o original é preservado.
function lwnfse_preg($padrao, $substituto, $texto)
{
    $r = preg_replace($padrao, $substituto, $texto);
    return ($r === null) ? $texto : $r;
}

// tomador.nome e servico.descricao: regra do XML (sem caracteres de controle).
//
// Os caracteres de controle são escritos como faixas \x{...} em vez de \p{C}
// e \P{C}: propriedade Unicode exige PCRE compilado com UCP, e onde não há o
// padrão não compila e o campo chega vazio na API.
function lwnfse_texto_xml($texto, $max = 0, $permitirQuebra = false)
{
    $texto = lwnfse_utf8($texto);
    if ($texto === '') {
        return '';
    }
    if ($permitirQuebra) {
        // Mantém \t (09) e \n (0A); o \r já virou \n na linha acima.
        $texto = lwnfse_preg('/\r\n?/', "\n", $texto);
        $texto = lwnfse_preg('/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}-\x{009F}]/u', '', $texto);
    } else {
        $texto = lwnfse_preg('/[\t\r\n]+/u', ' ', $texto);
        $texto = lwnfse_preg('/[\x{0000}-\x{001F}\x{007F}-\x{009F}]/u', '', $texto);
        $texto = lwnfse_preg('/ {2,}/', ' ', $texto);
    }
    $texto = trim($texto);
    return $max > 0 ? trim(lwnfse_cortar($texto, $max)) : $texto;
}

// Dígito verificador de CPF (11) ou CNPJ (14).
// Normaliza CPF/CNPJ para o formato que a API LideraNota espera: sem pontuação,
// em MAIÚSCULAS.
//
// NÃO use lwnfse_digitos() aqui. Desde julho/2026 o CNPJ pode ter letras nas
// 12 primeiras posições (CNPJ alfanumérico), e arrancar as letras produziria
// um documento truncado — a nota seria recusada sem explicação óbvia.
// Minúsculas também recusam: a API LideraNota não converte, então convertemos aqui.
function lwnfse_documento($documento)
{
    $d = preg_replace('/[^0-9A-Za-z]/', '', (string) $documento);
    return strtoupper($d);
}

// Valida o dígito verificador de CPF (11 dígitos) ou CNPJ (14 caracteres,
// alfanumérico ou não).
//
// No CNPJ alfanumérico o valor de cada caractere é o código ASCII menos 48
// (IN RFB 2229/2024): '0'..'9' valem 0..9 e 'A'..'Z' valem 17..42. Para um
// CNPJ só com dígitos a conta dá exatamente a mesma coisa de antes, então um
// algoritmo só atende os dois. Os 2 últimos caracteres são sempre números.
function lwnfse_documento_valido($documento)
{
    $d = lwnfse_documento($documento);
    $n = strlen($d);

    if ($n === 11) {
        if (!ctype_digit($d) || preg_match('/^(\d)\1+$/', $d)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $d[$i] * (($t + 1) - $i);
            }
            if ((int) $d[$t] !== ((10 * $soma) % 11) % 10) {
                return false;
            }
        }
        return true;
    }

    if ($n !== 14) {
        return false;
    }
    // Base alfanumérica, DV sempre numérico.
    if (!preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $d) || preg_match('/^(.)\1+$/', $d)) {
        return false;
    }
    // 13 pesos: o 2º DV usa todos; o 1º usa os 12 últimos.
    $pesos = array(6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2);
    for ($t = 12; $t < 14; $t++) {
        $peso = ($t === 12) ? array_slice($pesos, 1) : $pesos;
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (ord($d[$i]) - 48) * $peso[$i];
        }
        $resto = $soma % 11;
        if ((int) $d[$t] !== (($resto < 2) ? 0 : 11 - $resto)) {
            return false;
        }
    }
    return true;
}

// =====================================================================
// 5. LEITURA DAS NOTAS
// =====================================================================

// Lê as notas da notafiscal_vw, indexadas por nfsid.
// $somentePendentes = true traz só as pendentes (fora 'Autorizado',
// 'Cancelado' e 'Cancelada'); false traz tudo, para a sincronização.
function lwnfse_carregar_notas($ids, $somentePendentes = true)
{
    $ids = lwnfse_ids($ids);
    if (!$ids) {
        return array();
    }
    $sql = "SELECT * FROM notafiscal_vw WHERE nfsid IN (" . implode(',', $ids) . ")";
    if ($somentePendentes) {
        // As duas grafias: atualizarNotaFiscalDB() grava 'Cancelado' e o
        // getNotasNacional filtrava por 'Cancelada'; nota cancelada escapava.
        $sql .= " AND nfsstatus NOT IN ('Autorizado', 'Cancelado', 'Cancelada')";
    }
    $sql .= " ORDER BY nfsid";

    lwnfse_log('carregar_notas: SQL', $sql);
    $notas = array();
    $brutas = 0;
    foreach (lwnfse_db_consultar($sql) as $linha) {
        $brutas++;
        if (is_array($linha) && isset($linha['nfsid'])) {
            $notas[(int) $linha['nfsid']] = $linha;
        } else {
            // Linha sem a coluna nfsid: a view mudou ou lw_lookup devolveu
            // índice numérico. Explica nfsid vazio e chave 0 adiante.
            lwnfse_log('carregar_notas: LINHA SEM nfsid (descartada)', $linha);
        }
    }
    lwnfse_log('carregar_notas: ' . $brutas . ' linha(s) lida(s), '
        . count($notas) . ' indexada(s). nfsid: ' . implode(',', array_keys($notas)));
    return $notas;
}

// Acesso tolerante a coluna que pode não existir na view.
function lwnfse_campo($nota, $nome, $padrao = null)
{
    return (isset($nota[$nome]) && $nota[$nome] !== '') ? $nota[$nome] : $padrao;
}

// Base do idOperacao: prefixo + nfsid, um número estável da nota no
// sistema de origem.
function lwnfse_id_operacao_base($nota, $cfg)
{
    $prefixo = (string) lwnfse_cfg($cfg, 'LWNFSE_PREFIXO_ID_OPERACAO', 'LW-NFS-');
    return lwnfse_cortar($prefixo . (int) $nota['nfsid'], 60);
}

// Número da tentativa atual, lido do idOperacao gravado.
// 'LW-NFS-1234' => 1; 'LW-NFS-1234-3' => 3; nunca enviada => 0.
//
// Compara contra a base em vez de procurar '-\d+$' no fim: o próprio nfsid
// é numérico e seria confundido com o contador.
function lwnfse_tentativa($nota, $cfg)
{
    $gravado = lwnfse_campo($nota, 'nfsidoperacao');
    if ($gravado === null) {
        return 0;
    }
    $base = lwnfse_id_operacao_base($nota, $cfg);
    if ((string) $gravado === $base) {
        return 1;
    }
    if (strpos((string) $gravado, $base . '-') === 0) {
        $sufixo = substr((string) $gravado, strlen($base) + 1);
        if (ctype_digit($sufixo)) {
            return (int) $sufixo;
        }
    }
    return 1; // idOperacao fora do padrão (migrado à mão): trata como 1ª
}

// Monta o idOperacao de uma tentativa: 1 => base; 2+ => base-N.
function lwnfse_id_operacao_da_tentativa($nota, $cfg, $tentativa)
{
    $base = lwnfse_id_operacao_base($nota, $cfg);
    return ($tentativa <= 1) ? $base : lwnfse_cortar($base . '-' . (int) $tentativa, 64);
}

// idOperacao a usar AGORA.
//
// Reaproveita o gravado — reenviar o mesmo idOperacao é idempotente e nunca
// duplica. Só avança para a tentativa seguinte quando a nota foi REJEITADA,
// porque aí a API LideraNota já gravou a nota e o mesmo idOperacao devolveria sempre
// a rejeição, ignorando os dados corrigidos em silêncio.
//
// NÃO avança em: recusa na recepção (aceita:false, não foi gravada), falha de
// rede (a nota pode ter sido gravada) e pendente_intervencao (a DPS pode estar
// registrada na Sefin — duas NFS-e para a mesma contribuição).
function lwnfse_id_operacao($nota, $cfg)
{
    $tentativa = lwnfse_tentativa($nota, $cfg);
    if ($tentativa === 0) {
        return lwnfse_id_operacao_da_tentativa($nota, $cfg, 1);
    }
    if (lwnfse_campo($nota, 'nfslwstatus') === 'rejeitada') {
        return lwnfse_id_operacao_da_tentativa($nota, $cfg, $tentativa + 1);
    }
    return (string) lwnfse_campo($nota, 'nfsidoperacao');
}

// =====================================================================
// 5.5 IBS/CBS E INSTANTES
//
// A Reforma Tributaria entra na NFS-e em 01/01/2027. A API LideraNota monta o grupo
// a partir do cadastro do servico; a biblioteca NAO inventa cIndOp, CST,
// cClassTrib nem NBS. Aqui so se le o que a Sefin calculou e devolveu.
// =====================================================================

// Le uma chave de $cfg como booleano tolerante: 1, 'sim' e 'true' ligam.
function lwnfse_cfg_sim($cfg, $nome, $padrao = '0')
{
    $valor = lwnfse_cfg($cfg, $nome, $padrao);
    return $valor === true || $valor === 1
        || in_array(strtolower(trim((string) $valor)), array('1', 'sim', 'true'), true);
}

// Dinheiro da API: numero JSON nao negativo com ate duas casas decimais.
// Devolve centavos como inteiro, ou null se o valor nao couber no contrato.
// Nao arredonda entrada fiscal invalida: valor fora do formato vira null.
function lwnfse_ibs_centavos($valor)
{
    if ((!is_int($valor) && !is_float($valor)) || !is_finite((float) $valor)
        || $valor < 0 || $valor > PHP_INT_MAX / 100 - 1) {
        return null;
    }
    $centavos = $valor * 100;
    $inteiro = round($centavos);
    if (abs($centavos - $inteiro) > 0.00001) {
        return null;
    }
    return (int) $inteiro;
}

// Um grupo de esfera (ibs.estadual, ibs.municipal, cbs) do contrato.
function lwnfse_ibs_esfera_valida($esfera)
{
    if (!is_array($esfera)) {
        return false;
    }
    foreach (array('aliquota', 'aliquotaEfetiva') as $campo) {
        if (!isset($esfera[$campo])
            || (!is_int($esfera[$campo]) && !is_float($esfera[$campo]))
            || !is_finite((float) $esfera[$campo]) || $esfera[$campo] < 0) {
            return false;
        }
    }
    return isset($esfera['valor']) && lwnfse_ibs_centavos($esfera['valor']) !== null;
}

// Analisa o grupo valoresIbsCbs de uma Nota da API.
//
// A AUSENCIA DO GRUPO NAO E ERRO: acontece com o envio de IBS/CBS desligado,
// em nota autorizada antes da versao que o introduziu, e quando a API LideraNota nao
// conseguiu ler os valores do XML. A nota continua valida.
//
// cobrancaPendente = true significa: NAO cobrar automaticamente. Ou os
// valores vieram fora do contrato, ou o valor total da NFS-e difere do
// liquido -- caso em que o contador do prestador decide. Esta funcao nunca
// cria, altera nem bloqueia registro de cobranca; so informa.
function lwnfse_analisar_ibscbs($api)
{
    $r = array('presente' => false, 'valido' => true, 'valores' => null,
        'valorLiquidoCentavos' => null, 'valorTotalNfseCentavos' => null,
        'valorCobrarCentavos' => null, 'cobrancaPendente' => false,
        'motivo' => null);
    if (!is_array($api) || !array_key_exists('valoresIbsCbs', $api)) {
        return $r;
    }
    $r['presente'] = true;
    $v = $api['valoresIbsCbs'];
    $r['valores'] = $v;

    $valido = is_array($v);
    foreach (array('valorLiquido', 'valorTotalNfse', 'baseCalculo') as $campo) {
        $valido = $valido && isset($v[$campo]) && lwnfse_ibs_centavos($v[$campo]) !== null;
    }
    $valido = $valido && isset($v['ibs']) && is_array($v['ibs'])
        && isset($v['ibs']['valorTotal']) && lwnfse_ibs_centavos($v['ibs']['valorTotal']) !== null
        && isset($v['ibs']['estadual'], $v['ibs']['municipal'], $v['cbs'])
        && lwnfse_ibs_esfera_valida($v['ibs']['estadual'])
        && lwnfse_ibs_esfera_valida($v['ibs']['municipal'])
        && lwnfse_ibs_esfera_valida($v['cbs']);
    $r['valido'] = $valido;

    if (!$valido) {
        $r['cobrancaPendente'] = true;
        $r['motivo'] = 'Valores de IBS/CBS fora do contrato; conferir o XML e avisar o operador antes de cobrar.';
        return $r;
    }

    $r['valorLiquidoCentavos'] = lwnfse_ibs_centavos($v['valorLiquido']);
    $r['valorTotalNfseCentavos'] = lwnfse_ibs_centavos($v['valorTotalNfse']);
    // Em 2026 os dois sao iguais: a Sefin calcula IBS/CBS sem somar ao valor
    // da nota. Diferenca e assunto do contador, nao da biblioteca.
    if ($r['valorLiquidoCentavos'] !== $r['valorTotalNfseCentavos']) {
        $r['cobrancaPendente'] = true;
        $r['motivo'] = 'Valor total da NFS-e difere do valor liquido; consultar o contador antes de cobrar automaticamente.';
    } else {
        $r['valorCobrarCentavos'] = $r['valorTotalNfseCentavos'];
    }
    return $r;
}

// Le os valores de IBS/CBS a partir do nfsapijson ja gravado na nota.
// Util para a aplicacao de consulta mostrar o valor a cobrar sem ir a API.
function lwnfse_ibscbs_da_nota($nota)
{
    // Se a view de notas nao expuser nfsapijson, busca so essa coluna.
    if (!array_key_exists('nfsapijson', $nota) && isset($nota['nfsid'])) {
        foreach (lwnfse_db_consultar('SELECT nfsapijson FROM notafiscal WHERE nfsid = '
            . (int) $nota['nfsid'] . ' LIMIT 1') as $linha) {
            if (is_array($linha) && array_key_exists('nfsapijson', $linha)) {
                $nota['nfsapijson'] = $linha['nfsapijson'];
            }
        }
    }
    $json = lwnfse_campo($nota, 'nfsapijson', null);
    $api = is_array($json) ? $json : json_decode((string) $json, true);
    if (is_array($api) && isset($api['nota']) && is_array($api['nota'])) {
        $api = $api['nota'];
    }
    return lwnfse_analisar_ibscbs($api);
}

// Acrescenta o aviso de revisao da cobranca a uma mensagem, uma vez so.
function lwnfse_ibscbs_anexar($mensagem, $analise)
{
    if (empty($analise['cobrancaPendente'])) {
        return $mensagem;
    }
    $aviso = '[IBS/CBS: revisao da cobranca] ' . $analise['motivo'];
    if ($mensagem !== null && $mensagem !== '' && strpos($mensagem, '[IBS/CBS') !== false) {
        return $mensagem;   // ja anexado
    }
    return ($mensagem !== null && $mensagem !== '') ? $mensagem . ' ' . $aviso : $aviso;
}

// Converte o ocorridoEm (ISO 8601) num texto comparavel em UTC:
// 'AAAA-MM-DD HH:MM:SS.uuuuuu', 26 caracteres. null se invalido.
//
// Comparar instante, nao o texto recebido: a fila de entrega pode reordenar
// eventos, e dois formatos diferentes podem representar o mesmo momento.
function lwnfse_instante($iso)
{
    if (!is_string($iso) || trim($iso) === '') {
        return null;
    }
    $iso = trim($iso);
    // Microssegundos: o DateTime do PHP 7.1 perde o que passa de 6 casas.
    $fracao = '000000';
    if (preg_match('/\.(\d+)/', $iso, $m)) {
        $fracao = substr(str_pad($m[1], 6, '0'), 0, 6);
    }
    try {
        $d = new DateTime($iso);
        $d->setTimezone(new DateTimeZone('UTC'));
    } catch (Exception $e) {
        return null;
    }
    return $d->format('Y-m-d H:i:s') . '.' . $fracao;
}

// =====================================================================
// 6. MONTAGEM DO PAYLOAD
// =====================================================================

// true quando o tomador e do exterior.
//
// A API LideraNota so aceita tomador nacional com CPF/CNPJ: nota de tomador
// estrangeiro e emitida a mao no portal do Emissor Nacional.
//
// Generica de proposito, nao por sistema: le a coluna que a view de notas
// expuser (LWNFSE_COLUNA_PAIS, padrao 'pespais'). Base cuja view nao tem a
// coluna devolve false e nada muda. Os nomes do pais nacional sao
// configuraveis porque cada cadastro grafa de um jeito.
function lwnfse_tomador_exterior($nota, $cfg)
{
    $coluna = (string) lwnfse_cfg($cfg, 'LWNFSE_COLUNA_PAIS', 'pespais');
    if ($coluna === '' || !is_array($nota) || !array_key_exists($coluna, $nota)) {
        return false;
    }
    $pais = trim((string) $nota[$coluna]);
    if ($pais === '') {
        return false;   // em branco e o caso comum do cadastro nacional
    }
    $pais = function_exists('mb_strtolower') ? mb_strtolower($pais, 'UTF-8') : strtolower($pais);
    $nacionais = (string) lwnfse_cfg($cfg, 'LWNFSE_PAISES_NACIONAIS', 'brasil,brazil,br');
    foreach (explode(',', $nacionais) as $nome) {
        $nome = trim($nome);
        if ($nome === '') {
            continue;
        }
        $nome = function_exists('mb_strtolower') ? mb_strtolower($nome, 'UTF-8') : strtolower($nome);
        if ($nome === $pais) {
            return false;
        }
    }
    return true;
}

// Retencao do ISSQN da nota.
//
// A coluna da nota manda quando existe na linha; so na falta dela vale o
// parametro global LWNFSE_ISS_RETIDO. O nome da coluna sai de
// LWNFSE_COLUNA_RETENCAO (padrao 'nfsiss_retido'), porque nem toda base tem
// a mesma. Base sem a coluna continua exatamente como antes.
//
// array_key_exists, nao isset: a coluna pode existir com valor NULL, e isso
// e "nao retido", nao "coluna ausente".
function lwnfse_iss_retido($nota, $cfg)
{
    $coluna = (string) lwnfse_cfg($cfg, 'LWNFSE_COLUNA_RETENCAO', 'nfsiss_retido');
    if ($coluna !== '' && is_array($nota) && array_key_exists($coluna, $nota)) {
        $valor = $nota[$coluna];
        return $valor === true || $valor === 1
            || in_array(strtolower(trim((string) $valor)), array('1', 'sim', 'true'), true);
    }
    return lwnfse_cfg_sim($cfg, 'LWNFSE_ISS_RETIDO', '0');
}

// Lê e normaliza uma pessoa da nota (tomador ou intermediário) pelas
// colunas de prefixo $prefixo: pes (tomador) ou itm (intermediário, alias
// da view). Só normaliza, como o kit sempre fez com o tomador: pontuação do
// documento, DDI do telefone, Latin-1 no endereço, e-mail e telefone fora
// do formato descartados. Não valida presença nem dígito verificador: isso
// é de quem chama, porque as regras do tomador e do intermediário diferem.
function lwnfse_pessoa_da_nota($nota, $prefixo)
{
    $p = array(
        'documento' => lwnfse_documento(lwnfse_campo($nota, $prefixo . 'cpfcnpj', '')),
        'nome' => lwnfse_texto_xml(lwnfse_campo($nota, $prefixo . 'nome', ''), 300),
        'email' => '',
        'telefone' => '',
    );
    $email = lwnfse_texto_latin1(lwnfse_campo($nota, $prefixo . 'email', ''), 80);
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $p['email'] = $email;
    }
    $telefone = lwnfse_digitos(lwnfse_campo($nota, $prefixo . 'telefone', ''));
    if (strlen($telefone) > 11 && substr($telefone, 0, 2) === '55') {
        $telefone = substr($telefone, 2); // tira o DDI
    }
    if (strlen($telefone) === 10 || strlen($telefone) === 11) {
        $p['telefone'] = $telefone;
    }
    $p['cep'] = lwnfse_digitos(lwnfse_campo($nota, $prefixo . 'cep', ''));
    $p['codigoMunicipio'] = lwnfse_digitos(lwnfse_campo($nota, $prefixo . 'codigomunicipio', ''));
    $p['logradouro'] = lwnfse_texto_latin1(lwnfse_campo($nota, $prefixo . 'logradouro', ''), 255);
    $p['numero'] = lwnfse_texto_latin1(lwnfse_campo($nota, $prefixo . 'numero', ''), 60);
    $p['bairro'] = lwnfse_texto_latin1(lwnfse_campo($nota, $prefixo . 'bairro', ''), 60);
    // A API LideraNota não tem campo de UF: o município IBGE já a determina.
    $p['complemento'] = lwnfse_texto_latin1(lwnfse_campo($nota, $prefixo . 'complemento', ''), 156);
    $p['temEndereco'] = ($p['cep'] . $p['codigoMunicipio'] . $p['logradouro'] . $p['numero'] . $p['bairro']) !== '';
    return $p;
}

// Objeto da pessoa no corpo da nota (tomador ou intermediario), na ordem
// de chaves que o kit sempre usou. O endereço vai quando algum dos cinco
// campos obrigatórios dele foi preenchido.
function lwnfse_pessoa_objeto($p)
{
    $objeto = array('documento' => $p['documento'], 'nome' => $p['nome']);
    if ($p['email'] !== '') {
        $objeto['email'] = $p['email'];
    }
    if ($p['telefone'] !== '') {
        $objeto['telefone'] = $p['telefone'];
    }
    if ($p['temEndereco']) {
        $endereco = array(
            'cep' => $p['cep'], 'logradouro' => $p['logradouro'], 'numero' => $p['numero'],
            'bairro' => $p['bairro'], 'codigoMunicipio' => $p['codigoMunicipio'],
        );
        if ($p['complemento'] !== '') {
            $endereco['complemento'] = $p['complemento'];
        }
        $objeto['endereco'] = $endereco;
    }
    return $objeto;
}

// Monta o NotaRequest. Devolve array('ok', 'nota', 'idOperacao', 'erros').
// A validação local poupa ida e volta; a API LideraNota valida de novo.
//
// Não são enviados regime de apuração/tributação, tipo de emitente, série,
// data de emissão nem alíquota: na API LideraNota tudo isso vem do cadastro do
// prestador. As colunas nfsregime*, nfstipoemitente, nfsrpsserie e
// nfsaliquota deixam de alimentar a emissão.
function lwnfse_montar_nota($nota, $cfg)
{
    $erros = array();
    $idOperacao = lwnfse_id_operacao($nota, $cfg);

    $competencia = substr((string) lwnfse_campo($nota, 'nfscompetencia', ''), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $competencia)) {
        $erros[] = array('campo' => 'competencia', 'mensagem' => 'Competência ausente ou inválida.');
    }

    // convalor (valor da contribuição, quando a view o expõe) tem precedência;
    // nfsvalortotal é o reserva.
    $valorBruto = lwnfse_campo($nota, 'convalor', lwnfse_campo($nota, 'nfsvalortotal', 0));
    $valor = round((float) $valorBruto, 2);
    if ($valor < 0.01) {
        $erros[] = array('campo' => 'valores.valorServico', 'mensagem' => 'Valor do serviço deve ser no mínimo 0,01.');
    }

    $ctn = lwnfse_digitos(lwnfse_campo($nota, 'ctncodigo', ''));
    if (strlen($ctn) !== 6) {
        $erros[] = array('campo' => 'servico.codigoTributacaoNacional', 'mensagem' => 'Código de tributação nacional deve ter 6 dígitos.');
    } else {
        // Lista branca de serviços, por prestador. Vazia = sem filtro.
        // Serviço sem classificação IBS/CBS cadastrada é recusado na recepção;
        // com a lista, o operador vê o motivo antes de gastar o envio.
        $permitidos = trim((string) lwnfse_cfg($cfg, 'LWNFSE_SERVICOS_PERMITIDOS', ''));
        if ($permitidos !== '') {
            $lista = array();
            foreach (explode(',', $permitidos) as $codigo) {
                $codigo = lwnfse_digitos($codigo);
                if ($codigo !== '') {
                    $lista[] = $codigo;
                }
            }
            if ($lista && !in_array($ctn, $lista, true)) {
                $erros[] = array('campo' => 'servico.codigoTributacaoNacional',
                    'mensagem' => 'Serviço ' . $ctn . ' não habilitado para emissão pela API LideraNota.');
            }
        }
    }
    // Preserva zeros à esquerda ('001').
    $ctm = str_pad(lwnfse_digitos(lwnfse_campo($nota, 'ctmcodigo', '')), 3, '0', STR_PAD_LEFT);
    if (strlen($ctm) !== 3 || $ctm === '000') {
        $erros[] = array('campo' => 'servico.codigoTributacaoMunicipal', 'mensagem' => 'Código de tributação municipal deve ter 3 dígitos e ser diferente de 000.');
    }

    // Na API LideraNota, servico.descricao é a discriminação livre (o antigo nfsdescricao).
    $descricao = lwnfse_texto_xml(lwnfse_campo($nota, 'nfsdescricao', ''), 2000, true);
    if ($descricao === '') {
        $erros[] = array('campo' => 'servico.descricao', 'mensagem' => 'Descrição do serviço é obrigatória.');
    }

    $servico = array(
        'codigoTributacaoNacional' => $ctn,
        'codigoTributacaoMunicipal' => $ctm,
        'descricao' => $descricao,
    );
    // nbscodigo é gravado como '1.1806.20.00'; a API quer 9 dígitos.
    $nbs = lwnfse_digitos(lwnfse_campo($nota, 'nbscodigo', ''));
    if (strlen($nbs) === 9) {
        $servico['codigoNbs'] = $nbs;
    } elseif ($nbs !== '') {
        $erros[] = array('campo' => 'servico.codigoNbs', 'mensagem' => 'Código NBS deve ter 9 dígitos.');
    } elseif (lwnfse_cfg_sim($cfg, 'LWNFSE_EXIGIR_NBS', '0')) {
        // Com o envio de IBS/CBS ligado, o cNBS é obrigatório quando o
        // serviço não o tem cadastrado na API LideraNota (regra E0322).
        $erros[] = array('campo' => 'servico.codigoNbs',
            'mensagem' => 'Este prestador exige o código NBS de 9 dígitos na nota.');
    }
    $municipio = lwnfse_digitos(lwnfse_campo($nota, 'nfscodmunicipio', ''));
    if (strlen($municipio) === 7) {
        $servico['codigoMunicipioPrestacao'] = $municipio;
    } elseif ($municipio !== '') {
        $erros[] = array('campo' => 'servico.codigoMunicipioPrestacao', 'mensagem' => 'Código IBGE do município de prestação deve ter 7 dígitos.');
    }

    $issRetido = lwnfse_iss_retido($nota, $cfg);

    $requisicao = array(
        'idOperacao' => $idOperacao,
        'competencia' => $competencia,
        'servico' => $servico,
        'valores' => array('valorServico' => $valor, 'issRetido' => $issRetido),
    );

    // --- Tomador (existe quando a view traz pesid) ---
    if (lwnfse_campo($nota, 'pesid') !== null && lwnfse_tomador_exterior($nota, $cfg)) {
        // Vem ANTES de validar o documento de propósito: tomador do exterior
        // não tem CPF/CNPJ, e a mensagem genérica de documento inválido
        // esconderia do operador a causa real da recusa.
        $erros[] = array('campo' => 'tomador',
            'mensagem' => 'Tomador do exterior: emitir esta nota pelo portal do Emissor Nacional, não pela API LideraNota.');
    } elseif (lwnfse_campo($nota, 'pesid') !== null) {
        // Normalização comum ao tomador e ao intermediário; as regras de
        // presença e de dígito verificador abaixo são só do tomador.
        $pessoa = lwnfse_pessoa_da_nota($nota, 'pes');
        $documento = $pessoa['documento'];
        $ehCnpj = (strlen($documento) === 14);
        if (!lwnfse_documento_valido($documento)) {
            $erros[] = array('campo' => 'tomador.documento', 'mensagem' => 'CPF/CNPJ do tomador ausente ou com dígito verificador inválido.');
        }
        if ($pessoa['nome'] === '') {
            $erros[] = array('campo' => 'tomador.nome', 'mensagem' => 'Nome do tomador é obrigatório.');
        }

        // Endereço: obrigatório para tomador CNPJ e sempre que houver
        // retenção; opcional para CPF sem retenção, mas é tudo ou nada.
        // A API LideraNota recusa na recepção quando falta, sem consumir número de
        // DPS — a validação aqui só evita a ida e volta.
        //
        // LWNFSE_EXIGIR_TOMADOR_ENDERECO estende a exigência a TODO tomador,
        // inclusive CPF sem retenção. É o caso do prestador cujo indicador de
        // operação está na lista da regra E0234 com o envio de IBS/CBS ligado.
        $exigirSempre = lwnfse_cfg_sim($cfg, 'LWNFSE_EXIGIR_TOMADOR_ENDERECO', '0');
        $exigeEndereco = ($ehCnpj || $issRetido || $exigirSempre);
        $temEndereco = $pessoa['temEndereco'];

        if ($exigeEndereco && !$temEndereco) {
            if ($ehCnpj) {
                $msg = 'Tomador com CNPJ exige endereço; cadastre-o em pessoa.';
            } elseif ($issRetido) {
                $msg = 'ISS retido exige o endereço do tomador.';
            } else {
                $msg = 'Este prestador exige tomador identificado com endereço nacional completo.';
            }
            $erros[] = array('campo' => 'tomador.endereco', 'mensagem' => $msg);
        }

        if ($temEndereco) {
            if (strlen($pessoa['cep']) !== 8) {
                $erros[] = array('campo' => 'tomador.endereco.cep', 'mensagem' => 'CEP deve ter 8 dígitos.');
            }
            if (strlen($pessoa['codigoMunicipio']) !== 7) {
                $erros[] = array('campo' => 'tomador.endereco.codigoMunicipio', 'mensagem' => 'Código IBGE do município do tomador deve ter 7 dígitos.');
            }
            if ($pessoa['logradouro'] === '' || $pessoa['numero'] === '' || $pessoa['bairro'] === '') {
                $erros[] = array('campo' => 'tomador.endereco', 'mensagem' => 'Logradouro, número e bairro são obrigatórios quando há endereço.');
            }
        }
        $requisicao['tomador'] = lwnfse_pessoa_objeto($pessoa);
    } elseif ($issRetido) {
        $erros[] = array('campo' => 'tomador', 'mensagem' => 'ISS retido exige tomador identificado.');
    } elseif (lwnfse_cfg_sim($cfg, 'LWNFSE_EXIGIR_TOMADOR_ENDERECO', '0')) {
        // Nota a consumidor não identificado deixa de ser aceita nos serviços
        // da regra E0234 com o envio de IBS/CBS ligado.
        $erros[] = array('campo' => 'tomador',
            'mensagem' => 'Este prestador exige tomador identificado com endereço nacional completo.');
    }

    // --- Alíquota do Simples Nacional ---
    //
    // Só vai quando há retenção E o prestador apura o ISSQN pelo Simples
    // (regApTribSN = 1, o mesmo regime do cadastro do prestador na
    // LideraNota ou o enviado na nota). Enviar fora disso recusa a nota,
    // tanto quanto omitir no caso em que é exigida.
    //
    // É a alíquota EFETIVA do mês, que muda com a faixa de receita: a
    // API nunca a deduz do cadastro. Sai de nfsaliquota, em percentual
    // (3.5 = 3,5%).
    $regApTribSN = (string) lwnfse_cfg($cfg, 'LWNFSE_REG_AP_TRIB_SN', '');
    if ($issRetido && $regApTribSN === '1') {
        $aliquotaBruta = lwnfse_campo($nota, 'nfsaliquota',
            lwnfse_cfg($cfg, 'LWNFSE_ALIQUOTA_SIMPLES', null));
        if ($aliquotaBruta === null || $aliquotaBruta === '') {
            $erros[] = array('campo' => 'valores.aliquotaSimples',
                'mensagem' => 'Prestador do Simples com ISS retido exige a alíquota efetiva do mês (1,8 a 5) em nfsaliquota.');
        } else {
            $aliquota = round((float) $aliquotaBruta, 2);
            if ($aliquota < 1.8 || $aliquota > 5) {
                $erros[] = array('campo' => 'valores.aliquotaSimples',
                    'mensagem' => 'Alíquota do Simples fora da faixa de 1,8 a 5: ' . $aliquotaBruta
                        . '. Informe em percentual (3.5 = 3,5%), não em fração.');
            } else {
                $requisicao['valores']['aliquotaSimples'] = $aliquota;
            }
        }
    } elseif ($issRetido && $regApTribSN === '') {
        // Sem saber o regime não dá para decidir se a alíquota é exigida
        // ou proibida, e os dois erros recusam a nota.
        //
        // '0' = prestador NÃO OPTANTE do Simples. O domínio do cadastro da
        // API LideraNota (1, 2 e 3) só descreve optante, e para não optante a
        // aliquotaSimples é recusada — então '0' se comporta como 2 e 3.
        $erros[] = array('campo' => 'valores.aliquotaSimples',
            'mensagem' => 'Configure LWNFSE_REG_AP_TRIB_SN para emitir com ISS retido: '
                . '0 = não optante do Simples, 1 = apura o ISSQN pelo Simples, '
                . '2 ou 3 = optante que apura fora do Simples.');
    }

    $informacoes = lwnfse_texto_latin1(lwnfse_campo($nota, 'nfsinformacoes', ''), 2000);
    if ($informacoes !== '') {
        $requisicao['informacoesComplementares'] = $informacoes;
    }

    // Dados fiscais do prestador na nota. Chaves desligadas = nada muda.
    $fiscais = lwnfse_dados_fiscais_da_nota($nota, $cfg);
    // Campos da nota por coluna (kit 1.1.0), aplicados por cima do
    // resultado acima. Coluna ausente, NULL ou vazia = nada muda.
    $fiscais = lwnfse_colunas_da_nota($nota, $cfg, $fiscais, $issRetido);
    foreach ($fiscais['erros'] as $erroFiscal) {
        $erros[] = $erroFiscal;
    }
    // Ordem do contrato dentro de valores: tribISSQN, tpImunidade,
    // exigSusp e tpRetISSQN antes de totTrib; tribFed por último.
    foreach ($fiscais['valores'] as $chaveValor => $valorDaNota) {
        $requisicao['valores'][$chaveValor] = $valorDaNota;
    }
    if ($fiscais['omitirIssRetido']) {
        // Com tpRetISSQN na nota, issRetido não vai: o contrato o torna
        // opcional com tpRetISSQN e o proíbe com tpRetISSQN 3.
        unset($requisicao['valores']['issRetido']);
    }
    if ($fiscais['emitente']) {
        $requisicao['emitente'] = $fiscais['emitente'];
    }
    if ($fiscais['totTrib'] !== null) {
        $requisicao['valores']['totTrib'] = $fiscais['totTrib'];
    }
    if ($fiscais['tribFed'] !== null) {
        $requisicao['valores']['tribFed'] = $fiscais['tribFed'];
    }
    if ($fiscais['ibsCbs'] !== null) {
        $requisicao['ibsCbs'] = $fiscais['ibsCbs'];
    }
    if ($fiscais['intermediario'] !== null) {
        $requisicao['intermediario'] = $fiscais['intermediario'];
    }

    return array('ok' => count($erros) === 0, 'nota' => $requisicao,
        'idOperacao' => $idOperacao, 'erros' => $erros);
}

// =====================================================================
// 6.1 DADOS FISCAIS DO PRESTADOR NA NOTA (contrato v0.15.0)
// =====================================================================
//
// Cada campo é ligado por uma chave própria de apiDetalhe, que nasce
// DESLIGADA. Com todas desligadas a requisição é idêntica à de antes.
// Ligado, o campo vai na nota e prevalece sobre o cadastro do prestador na
// LideraNota só para essa nota; desligado, vale o cadastro.
//
// Os valores vão EXATAMENTE como configurados: a biblioteca não soma, não
// completa, não converte e não arredonda (é o sistema do prestador quem
// calcula). Valor fora do formato do contrato vira erro local, antes do
// envio, com o nome do campo da API.

// Decimal canônico do contrato: sem sinal, sem zero à esquerda, ponto como
// separador, até 2 casas ("0", "6", "6.5", "13.45"). $maxInteiro limita os
// dígitos da parte inteira.
function lwnfse_decimal_canonico($valor, $maxInteiro)
{
    if (!is_string($valor)) {
        return false;
    }
    return preg_match('/^(0|[1-9][0-9]{0,' . ((int) $maxInteiro - 1) . '})(\.[0-9]{1,2})?$/', $valor) === 1;
}

// Percentual do contrato: decimal canônico de 0 a 100, até 2 casas.
function lwnfse_percentual_valido($valor)
{
    if (!lwnfse_decimal_canonico($valor, 3)) {
        return false;
    }
    $partes = explode('.', $valor);
    $inteiro = (int) $partes[0];
    $decimais = isset($partes[1]) ? $partes[1] : '';
    return $inteiro < 100 || ($inteiro === 100 && trim($decimais, '0') === '');
}

// Inscrição Municipal do contrato: valor literal, sem ajuste, de 1 a 15
// caracteres UTF-8, não só espaços e sem caractere de controle.
function lwnfse_im_valida($im)
{
    if (!is_string($im)) {
        return false;
    }
    $tamanhoIm = preg_match_all('/./us', $im);
    return !($tamanhoIm === false || $tamanhoIm < 1 || $tamanhoIm > 15 || trim($im) === ''
        || preg_match('/[\x{0000}-\x{001F}\x{007F}]/u', $im) !== 0);
}

// Lê uma chave de três estados: '' ou '0' = desligada (null);
// 'sim', '1' ou 'true' = true; 'nao', 'não' ou 'false' = false.
// Outro valor devolve a string 'invalido'.
function lwnfse_cfg_tres_estados($cfg, $nome)
{
    $bruto = strtolower(trim((string) lwnfse_cfg($cfg, $nome, '')));
    if ($bruto === '' || $bruto === '0') {
        return null;
    }
    if (in_array($bruto, array('sim', '1', 'true'), true)) {
        return true;
    }
    if (in_array($bruto, array('nao', 'não', 'false'), true)) {
        return false;
    }
    return 'invalido';
}

// Devolve array('emitente' => array, 'totTrib' => array|null,
// 'ibsCbs' => array|null, 'erros' => array).
function lwnfse_dados_fiscais_da_nota($nota, $cfg)
{
    $r = array('emitente' => array(), 'totTrib' => null, 'ibsCbs' => null, 'erros' => array());

    // --- emitente.regApTribSN (só prestador ME/EPP; a API recusa nos demais)
    if (lwnfse_cfg_sim($cfg, 'LWNFSE_ENVIAR_REG_AP_TRIB_SN', '0')) {
        $regime = trim((string) lwnfse_cfg($cfg, 'LWNFSE_REG_AP_TRIB_SN', ''));
        if (in_array($regime, array('1', '2', '3'), true)) {
            $r['emitente']['regApTribSN'] = (int) $regime;
        } else {
            $r['erros'][] = array('campo' => 'emitente.regApTribSN',
                'mensagem' => 'LWNFSE_ENVIAR_REG_AP_TRIB_SN ligada exige LWNFSE_REG_AP_TRIB_SN 1, 2 ou 3.');
        }
    }

    // --- emitente.enviarInscricaoMunicipal / inscricaoMunicipal
    $enviarIm = lwnfse_cfg_tres_estados($cfg, 'LWNFSE_ENVIAR_IM');
    if ($enviarIm === 'invalido') {
        $r['erros'][] = array('campo' => 'emitente.enviarInscricaoMunicipal',
            'mensagem' => 'LWNFSE_ENVIAR_IM aceita vazio (desligada), sim ou nao.');
    } elseif ($enviarIm === true) {
        $r['emitente']['enviarInscricaoMunicipal'] = true;
        $im = (string) lwnfse_cfg($cfg, 'LWNFSE_INSCRICAO_MUNICIPAL', '');
        if ($im !== '') {
            if (!lwnfse_im_valida($im)) {
                $r['erros'][] = array('campo' => 'emitente.inscricaoMunicipal',
                    'mensagem' => 'LWNFSE_INSCRICAO_MUNICIPAL deve ter de 1 a 15 caracteres válidos.');
            } else {
                $r['emitente']['inscricaoMunicipal'] = $im;
            }
        }
    } elseif ($enviarIm === false) {
        // false nunca vai junto com a IM: a API recusa a combinação.
        $r['emitente']['enviarInscricaoMunicipal'] = false;
    }

    // --- ibsCbs.enviar
    $enviarIbs = lwnfse_cfg_tres_estados($cfg, 'LWNFSE_IBSCBS_ENVIAR');
    if ($enviarIbs === 'invalido') {
        $r['erros'][] = array('campo' => 'ibsCbs.enviar',
            'mensagem' => 'LWNFSE_IBSCBS_ENVIAR aceita vazio (desligada), sim ou nao.');
    } elseif ($enviarIbs !== null) {
        $r['ibsCbs'] = array('enviar' => $enviarIbs);
    }

    // --- valores.totTrib, um só formato por nota
    $formato = trim((string) lwnfse_cfg($cfg, 'LWNFSE_TOT_TRIB_FORMATO', ''));
    if ($formato === 'pTotTribSN') {
        $percentual = trim((string) lwnfse_cfg($cfg, 'LWNFSE_P_TOT_TRIB_SN', ''));
        if (lwnfse_percentual_valido($percentual)) {
            $r['totTrib'] = array('pTotTribSN' => $percentual);
        } else {
            $r['erros'][] = array('campo' => 'valores.totTrib.pTotTribSN',
                'mensagem' => 'LWNFSE_P_TOT_TRIB_SN deve ser percentual de 0 a 100 com até 2 casas e ponto (ex.: 6.00).');
        }
    } elseif ($formato === 'pTotTrib') {
        $grupo = array();
        foreach (array('Fed' => 'FED', 'Est' => 'EST', 'Mun' => 'MUN') as $sufixo => $chaveCfg) {
            $percentual = trim((string) lwnfse_cfg($cfg, 'LWNFSE_P_TOT_TRIB_' . $chaveCfg, ''));
            if (lwnfse_percentual_valido($percentual)) {
                $grupo['pTotTrib' . $sufixo] = $percentual;
            } else {
                $r['erros'][] = array('campo' => 'valores.totTrib.pTotTrib.pTotTrib' . $sufixo,
                    'mensagem' => 'LWNFSE_P_TOT_TRIB_' . $chaveCfg . ' deve ser percentual de 0 a 100 com até 2 casas e ponto (ex.: 13.45).');
            }
        }
        if (count($grupo) === 3) {
            $r['totTrib'] = array('pTotTrib' => $grupo);
        }
    } elseif ($formato === 'vTotTrib') {
        $colunas = array_map('trim', explode(',', (string) lwnfse_cfg($cfg, 'LWNFSE_COLUNAS_V_TOT_TRIB', '')));
        if (count($colunas) !== 3 || in_array('', $colunas, true)) {
            $r['erros'][] = array('campo' => 'valores.totTrib.vTotTrib',
                'mensagem' => 'LWNFSE_COLUNAS_V_TOT_TRIB deve ter três colunas da nota: federal,estadual,municipal.');
        } else {
            $grupo = array();
            foreach (array('Fed', 'Est', 'Mun') as $i => $sufixo) {
                $bruto = lwnfse_campo($nota, $colunas[$i], null);
                $texto = ($bruto === null) ? '' : trim((string) $bruto);
                if (lwnfse_decimal_canonico($texto, 15)) {
                    $grupo['vTotTrib' . $sufixo] = $texto;
                } else {
                    $r['erros'][] = array('campo' => 'valores.totTrib.vTotTrib.vTotTrib' . $sufixo,
                        'mensagem' => 'Coluna ' . $colunas[$i] . ' ausente, vazia ou fora do formato em reais com ponto e até 2 casas (ex.: 12.34).');
                }
            }
            if (count($grupo) === 3) {
                $r['totTrib'] = array('vTotTrib' => $grupo);
            }
        }
    } elseif ($formato !== '' && $formato !== '0') {
        $r['erros'][] = array('campo' => 'valores.totTrib',
            'mensagem' => 'LWNFSE_TOT_TRIB_FORMATO aceita vazio ou 0 (desligada), pTotTribSN, pTotTrib ou vTotTrib.');
    }

    return $r;
}

// =====================================================================
// 6.2 CAMPOS DA NOTA POR COLUNA (kit 1.1.0)
// =====================================================================
//
// Todo campo da nota do contrato pode vir de uma coluna OPCIONAL, de nome
// fixo, da notafiscal_vw. Coluna ausente na view, NULL ou vazia = não
// informada: vale a chave da apiDetalhe onde ela existe; onde não existe,
// o campo não vai. Coluna informada prevalece sobre a apiDetalhe só para
// aquela nota. Nenhuma dessas colunas é gravada pela biblioteca.
//
// Os valores vão como lidos: quem calcula é o sistema do prestador. Nada
// de float, round, number_format, soma ou conversão:
//   decimal   texto canônico com ponto e até 2 casas (o DECIMAL do MySQL
//             já chega ao PHP assim: "0.00", "1500.00")
//   enum      texto com um dos valores da enumeração; vira inteiro só
//             depois de conferido ("2a" é recusado, não vira 2)
//   liga      sim = true, nao = false; 0 e 1 NÃO são aceitos, de
//             propósito: formulário que grava 0 em campo vazio não pode
//             desligar nada em silêncio
//   codigo    exatamente como lido, sem trim, sem tirar pontuação, sem
//             completar zeros
// Valor fora do formato recusa a nota antes do envio (VALIDACAO_LOCAL),
// com o caminho do campo do contrato.
//
// A validação local se limita ao formato e às combinações que o próprio
// contrato exige (grupo com campos obrigatórios, um só formato de
// totTrib, issRetido x tpRetISSQN, CST com cClassTrib, enviar = false com
// código ou com Inscrição Municipal). Perfil do prestador, comparação com
// o valor do serviço, tabelas oficiais e exigências de presença que a
// Sefin decide ficam com a API.

// Mapa campo do contrato -> fonte. Dados puros, um item por campo-folha da
// nota do contrato (v0.15.0), sem introspecção. Serve à montagem, ao teste
// de cobertura do contrato e ao documento de estrutura.
//
//   json     tipo JSON do campo no corpo (string, number, boolean)
//   fonte    coluna (da nota), alias (da view), derivacao ou apiDetalhe
//   colunas  colunas e alias que alimentam o campo (DDL do kit)
//   coluna   coluna lida para o campo (só nos campos por coluna da 1.1.0)
//   leitura  base (como o kit sempre leu), decimal, enum, liga, codigo,
//            im ou pessoa (intermediário)
function lwnfse_mapa_campos()
{
    static $mapa = null;
    if ($mapa !== null) {
        return $mapa;
    }
    $cstPisCofins = array('00', '01', '02', '03', '04', '05', '06', '07', '08', '09', '49', '50', '51', '52',
        '53', '54', '55', '56', '60', '61', '62', '63', '64', '65', '66', '67', '70', '71', '72', '73', '74',
        '75', '98', '99');
    $mapa = array(
        // ---- campos que o kit já enviava por nota (não mudam) -----------
        'idOperacao' => array('json' => 'string', 'fonte' => 'derivacao', 'colunas' => array('nfsid', 'nfsidoperacao', 'nfslwstatus'),
            'leitura' => 'base', 'nota' => 'lwnfse_id_operacao(): LWNFSE_PREFIXO_ID_OPERACAO + nfsid + tentativa'),
        'competencia' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfscompetencia'), 'leitura' => 'base'),
        'tomador.documento' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pesid', 'pescpfcnpj'), 'leitura' => 'base'),
        'tomador.nome' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pesnome'), 'leitura' => 'base'),
        'tomador.email' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pesemail'), 'leitura' => 'base'),
        'tomador.telefone' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pestelefone'), 'leitura' => 'base'),
        'tomador.endereco.cep' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pescep'), 'leitura' => 'base'),
        'tomador.endereco.logradouro' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('peslogradouro'), 'leitura' => 'base'),
        'tomador.endereco.numero' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pesnumero'), 'leitura' => 'base'),
        'tomador.endereco.complemento' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pescomplemento'), 'leitura' => 'base'),
        'tomador.endereco.bairro' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pesbairro'), 'leitura' => 'base'),
        'tomador.endereco.codigoMunicipio' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('pescodigomunicipio'), 'leitura' => 'base'),
        'servico.codigoTributacaoNacional' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('ctncodigo'), 'leitura' => 'base'),
        'servico.codigoTributacaoMunicipal' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('ctmcodigo'), 'leitura' => 'base'),
        'servico.codigoNbs' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('nbscodigo'), 'leitura' => 'base'),
        'servico.descricao' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsdescricao'), 'leitura' => 'base'),
        'servico.codigoMunicipioPrestacao' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfscodmunicipio'), 'leitura' => 'base'),
        'valores.valorServico' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfsvalortotal'), 'leitura' => 'base',
            'nota' => 'convalor, quando a view a expõe, tem precedência'),
        'valores.issRetido' => array('json' => 'boolean', 'fonte' => 'coluna', 'colunas' => array('nfsiss_retido'), 'leitura' => 'base',
            'nota' => 'coluna de LWNFSE_COLUNA_RETENCAO; omitido quando a nota traz tpRetISSQN'),
        'valores.aliquotaSimples' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfsaliquota'), 'leitura' => 'base'),
        'informacoesComplementares' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsinformacoes'), 'leitura' => 'base'),

        // ---- emitente (a coluna prevalece sobre a apiDetalhe) -------------
        'emitente.regApTribSN' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfsregaptribsn'),
            'coluna' => 'nfsregaptribsn', 'leitura' => 'enum', 'valores' => array('0', '1', '2', '3'),
            'apiDetalhe' => array('LWNFSE_ENVIAR_REG_AP_TRIB_SN', 'LWNFSE_REG_AP_TRIB_SN')),
        'emitente.inscricaoMunicipal' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsemitim'),
            'coluna' => 'nfsemitim', 'leitura' => 'im', 'apiDetalhe' => array('LWNFSE_INSCRICAO_MUNICIPAL')),
        'emitente.enviarInscricaoMunicipal' => array('json' => 'boolean', 'fonte' => 'coluna', 'colunas' => array('nfsenviarim'),
            'coluna' => 'nfsenviarim', 'leitura' => 'liga', 'apiDetalhe' => array('LWNFSE_ENVIAR_IM')),

        // ---- ISSQN de não optante -----------------------------------------
        'valores.tribISSQN' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfstribissqn'),
            'coluna' => 'nfstribissqn', 'leitura' => 'enum', 'valores' => array('1', '2', '4')),
        'valores.tpImunidade' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfstpimunidade'),
            'coluna' => 'nfstpimunidade', 'leitura' => 'enum', 'valores' => array('1', '2', '3', '4', '5')),
        'valores.exigSusp.tpSusp' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfstpsusp'),
            'coluna' => 'nfstpsusp', 'leitura' => 'enum', 'valores' => array('1', '2')),
        'valores.exigSusp.nProcesso' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsnprocesso'),
            'coluna' => 'nfsnprocesso', 'leitura' => 'codigo', 'padrao' => '/^[0-9]{30}$/', 'descricao' => '30 dígitos'),
        'valores.tpRetISSQN' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfstpretissqn'),
            'coluna' => 'nfstpretissqn', 'leitura' => 'enum', 'valores' => array('1', '2', '3')),

        // ---- total aproximado dos tributos (um só formato por nota) -----
        'valores.totTrib.vTotTrib.vTotTribFed' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsvtottribfed'), 'coluna' => 'nfsvtottribfed', 'leitura' => 'decimal', 'inteiros' => 15,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_COLUNAS_V_TOT_TRIB')),
        'valores.totTrib.vTotTrib.vTotTribEst' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsvtottribest'), 'coluna' => 'nfsvtottribest', 'leitura' => 'decimal', 'inteiros' => 15,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_COLUNAS_V_TOT_TRIB')),
        'valores.totTrib.vTotTrib.vTotTribMun' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsvtottribmun'), 'coluna' => 'nfsvtottribmun', 'leitura' => 'decimal', 'inteiros' => 15,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_COLUNAS_V_TOT_TRIB')),
        'valores.totTrib.pTotTrib.pTotTribFed' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsptottribfed'), 'coluna' => 'nfsptottribfed', 'leitura' => 'decimal', 'inteiros' => 3,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_P_TOT_TRIB_FED')),
        'valores.totTrib.pTotTrib.pTotTribEst' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsptottribest'), 'coluna' => 'nfsptottribest', 'leitura' => 'decimal', 'inteiros' => 3,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_P_TOT_TRIB_EST')),
        'valores.totTrib.pTotTrib.pTotTribMun' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsptottribmun'), 'coluna' => 'nfsptottribmun', 'leitura' => 'decimal', 'inteiros' => 3,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_P_TOT_TRIB_MUN')),
        'valores.totTrib.pTotTribSN' => array('json' => 'string', 'fonte' => 'coluna',
            'colunas' => array('nfstottribformato', 'nfsptottribsn'), 'coluna' => 'nfsptottribsn', 'leitura' => 'decimal', 'inteiros' => 3,
            'apiDetalhe' => array('LWNFSE_TOT_TRIB_FORMATO', 'LWNFSE_P_TOT_TRIB_SN')),

        // ---- tributos federais ------------------------------------------
        'valores.tribFed.piscofins.CST' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfspiscofinscst'),
            'coluna' => 'nfspiscofinscst', 'leitura' => 'codigo', 'padrao' => '/^(' . implode('|', $cstPisCofins) . ')$/',
            'descricao' => 'um dos CST do PIS/COFINS com 2 dígitos (' . implode(', ', $cstPisCofins) . ')'),
        'valores.tribFed.piscofins.vBCPisCofins' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsvbcpiscofins'),
            'coluna' => 'nfsvbcpiscofins', 'leitura' => 'decimal', 'inteiros' => 15),
        'valores.tribFed.piscofins.pAliqPis' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfspaliqpis'),
            'coluna' => 'nfspaliqpis', 'leitura' => 'decimal', 'inteiros' => 2),
        'valores.tribFed.piscofins.pAliqCofins' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfspaliqcofins'),
            'coluna' => 'nfspaliqcofins', 'leitura' => 'decimal', 'inteiros' => 2),
        'valores.tribFed.piscofins.vPis' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsvpis'),
            'coluna' => 'nfsvpis', 'leitura' => 'decimal', 'inteiros' => 15),
        'valores.tribFed.piscofins.vCofins' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsvcofins'),
            'coluna' => 'nfsvcofins', 'leitura' => 'decimal', 'inteiros' => 15),
        'valores.tribFed.piscofins.tpRetPisCofins' => array('json' => 'number', 'fonte' => 'coluna', 'colunas' => array('nfstpretpiscofins'),
            'coluna' => 'nfstpretpiscofins', 'leitura' => 'enum', 'valores' => array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9')),
        'valores.tribFed.vRetCP' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsvretcp'),
            'coluna' => 'nfsvretcp', 'leitura' => 'decimal', 'inteiros' => 15),
        'valores.tribFed.vRetIRRF' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsvretirrf'),
            'coluna' => 'nfsvretirrf', 'leitura' => 'decimal', 'inteiros' => 15),
        'valores.tribFed.vRetCSLL' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsvretcsll'),
            'coluna' => 'nfsvretcsll', 'leitura' => 'decimal', 'inteiros' => 15),

        // ---- IBS/CBS ----------------------------------------------------
        'ibsCbs.enviar' => array('json' => 'boolean', 'fonte' => 'coluna', 'colunas' => array('nfsibscbsenviar'),
            'coluna' => 'nfsibscbsenviar', 'leitura' => 'liga', 'apiDetalhe' => array('LWNFSE_IBSCBS_ENVIAR')),
        'ibsCbs.codigoIndicadorOperacao' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsibscbscindop'),
            'coluna' => 'nfsibscbscindop', 'leitura' => 'codigo', 'padrao' => '/^[0-9]{6}$/', 'descricao' => '6 dígitos'),
        'ibsCbs.codigoSituacaoTributaria' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsibscbscst'),
            'coluna' => 'nfsibscbscst', 'leitura' => 'codigo', 'padrao' => '/^[0-9]{3}$/', 'descricao' => '3 dígitos'),
        'ibsCbs.codigoClassificacaoTributaria' => array('json' => 'string', 'fonte' => 'coluna', 'colunas' => array('nfsibscbscclasstrib'),
            'coluna' => 'nfsibscbscclasstrib', 'leitura' => 'codigo', 'padrao' => '/^[0-9]{6}$/', 'descricao' => '6 dígitos'),

        // ---- intermediário (pessoa ligada à nota por nfs_itmpesid) ------
        'intermediario.documento' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('nfs_itmpesid', 'itmid', 'itmcpfcnpj'), 'leitura' => 'pessoa'),
        'intermediario.nome' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmnome'), 'leitura' => 'pessoa'),
        'intermediario.email' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmemail'), 'leitura' => 'pessoa'),
        'intermediario.telefone' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmtelefone'), 'leitura' => 'pessoa'),
        'intermediario.endereco.cep' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmcep'), 'leitura' => 'pessoa'),
        'intermediario.endereco.logradouro' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmlogradouro'), 'leitura' => 'pessoa'),
        'intermediario.endereco.numero' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmnumero'), 'leitura' => 'pessoa'),
        'intermediario.endereco.complemento' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmcomplemento'), 'leitura' => 'pessoa'),
        'intermediario.endereco.bairro' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmbairro'), 'leitura' => 'pessoa'),
        'intermediario.endereco.codigoMunicipio' => array('json' => 'string', 'fonte' => 'alias', 'colunas' => array('itmcodigomunicipio'), 'leitura' => 'pessoa'),
    );
    return $mapa;
}

// Lê a coluna de um campo do mapa, pela regra de leitura do campo.
// Devolve array('informada' => bool, 'valor' => mixed, 'erro' => array|null).
// Não informada = coluna ausente na linha, NULL ou ''.
function lwnfse_ler_campo($nota, $campo)
{
    $mapa = lwnfse_mapa_campos();
    $def = $mapa[$campo];
    $coluna = $def['coluna'];
    $r = array('informada' => false, 'valor' => null, 'erro' => null);
    $bruto = lwnfse_campo($nota, $coluna);
    if ($bruto === null) {
        return $r;
    }
    $r['informada'] = true;
    $texto = (string) $bruto;
    $mensagem = null;

    if ($def['leitura'] === 'decimal') {
        $texto = trim($texto);
        if (lwnfse_decimal_canonico($texto, $def['inteiros'])) {
            $r['valor'] = $texto;
        } else {
            $mensagem = 'Coluna ' . $coluna . ' fora do formato: número sem sinal, com ponto, até 2 casas e até '
                . $def['inteiros'] . ' dígitos antes do ponto, sem zero à esquerda (ex.: '
                . ($def['inteiros'] >= 15 ? '1500.00' : '6.00') . '). O valor vai como está, sem conversão: '
                . 'corrija na nota.';
        }
    } elseif ($def['leitura'] === 'enum') {
        if (preg_match('/^[0-9]$/', $texto) === 1 && in_array($texto, $def['valores'], true)) {
            $r['valor'] = (int) $texto;
        } else {
            $mensagem = 'Coluna ' . $coluna . ' aceita ' . implode(', ', $def['valores']) . '.';
        }
    } elseif ($def['leitura'] === 'liga') {
        if ($texto === 'sim') {
            $r['valor'] = true;
        } elseif ($texto === 'nao') {
            $r['valor'] = false;
        } else {
            $mensagem = 'Coluna ' . $coluna . ' aceita sim ou nao (minúsculas, sem acento); vazia vale a configuração.';
        }
    } elseif ($def['leitura'] === 'codigo') {
        if (preg_match($def['padrao'], $texto) === 1) {
            $r['valor'] = $texto;
        } else {
            $mensagem = 'Coluna ' . $coluna . ' fora do formato do contrato: ' . $def['descricao'] . ', exatamente como vai na nota.';
        }
    } elseif ($def['leitura'] === 'im') {
        if (lwnfse_im_valida($texto)) {
            $r['valor'] = $texto;
        } else {
            $mensagem = 'Coluna ' . $coluna . ' deve ter de 1 a 15 caracteres válidos.';
        }
    }
    if ($mensagem !== null) {
        $r['erro'] = array('campo' => $campo, 'mensagem' => $mensagem);
    }
    return $r;
}

// Tira de $erros os erros do campo $campo e dos campos abaixo dele.
// Usado quando a coluna da nota prevalece sobre a chave da apiDetalhe: o
// erro da chave deixa de valer para aquela nota.
function lwnfse_erros_sem($erros, $campo)
{
    $restantes = array();
    foreach ($erros as $erro) {
        $nome = isset($erro['campo']) ? (string) $erro['campo'] : '';
        if ($nome !== $campo && strpos($nome, $campo . '.') !== 0) {
            $restantes[] = $erro;
        }
    }
    return $restantes;
}

// Aplica as colunas da nota por cima do resultado de
// lwnfse_dados_fiscais_da_nota(). Sem nenhuma coluna informada, devolve o
// mesmo resultado, só com as chaves novas vazias.
//
// Devolve array('emitente' => array, 'totTrib' => array|null,
// 'ibsCbs' => array|null, 'valores' => array, 'tribFed' => array|null,
// 'intermediario' => array|null, 'omitirIssRetido' => bool,
// 'erros' => array).
function lwnfse_colunas_da_nota($nota, $cfg, $fiscais, $issRetido)
{
    $r = $fiscais;
    $r['valores'] = array();
    $r['tribFed'] = null;
    $r['intermediario'] = null;
    $r['omitirIssRetido'] = false;
    $novos = array();

    // --- emitente.regApTribSN: 1, 2 ou 3 vai mesmo com a chave desligada;
    // 0 desliga na nota. Não muda a decisão da aliquotaSimples, que segue
    // LWNFSE_REG_AP_TRIB_SN como sempre.
    $emitente = $r['emitente'];
    $lido = lwnfse_ler_campo($nota, 'emitente.regApTribSN');
    if ($lido['informada']) {
        $r['erros'] = lwnfse_erros_sem($r['erros'], 'emitente.regApTribSN');
        unset($emitente['regApTribSN']);
        if ($lido['erro'] !== null) {
            $novos[] = $lido['erro'];
        } elseif ($lido['valor'] !== 0) {
            $emitente['regApTribSN'] = $lido['valor'];
        }
    }

    // --- Inscrição Municipal. Envio = nfsenviarim; senão true se a nota
    // traz a IM; senão LWNFSE_ENVIAR_IM. IM = nfsemitim; senão
    // LWNFSE_INSCRICAO_MUNICIPAL; só vai com envio true.
    $lidoEnviar = lwnfse_ler_campo($nota, 'emitente.enviarInscricaoMunicipal');
    $lidoIm = lwnfse_ler_campo($nota, 'emitente.inscricaoMunicipal');
    if ($lidoEnviar['informada'] || $lidoIm['informada']) {
        $r['erros'] = lwnfse_erros_sem($r['erros'], 'emitente.enviarInscricaoMunicipal');
        $r['erros'] = lwnfse_erros_sem($r['erros'], 'emitente.inscricaoMunicipal');
        unset($emitente['enviarInscricaoMunicipal'], $emitente['inscricaoMunicipal']);
        if ($lidoEnviar['erro'] !== null) {
            $novos[] = $lidoEnviar['erro'];
        }
        if ($lidoIm['erro'] !== null) {
            $novos[] = $lidoIm['erro'];
        }
        if ($lidoEnviar['erro'] === null && $lidoIm['erro'] === null) {
            $enviar = $lidoEnviar['informada'] ? $lidoEnviar['valor'] : true;
            if ($enviar === false && $lidoIm['informada']) {
                $novos[] = array('campo' => 'emitente.enviarInscricaoMunicipal',
                    'mensagem' => 'Coluna nfsenviarim = nao com nfsemitim preenchida: o contrato não aceita '
                        . 'enviarInscricaoMunicipal false junto com a inscrição. Esvazie uma das duas.');
            } else {
                $emitente['enviarInscricaoMunicipal'] = $enviar;
                if ($enviar === true) {
                    if ($lidoIm['informada']) {
                        $emitente['inscricaoMunicipal'] = $lidoIm['valor'];
                    } else {
                        $imConfig = (string) lwnfse_cfg($cfg, 'LWNFSE_INSCRICAO_MUNICIPAL', '');
                        if ($imConfig !== '' && lwnfse_im_valida($imConfig)) {
                            $emitente['inscricaoMunicipal'] = $imConfig;
                        } elseif ($imConfig !== '') {
                            $novos[] = array('campo' => 'emitente.inscricaoMunicipal',
                                'mensagem' => 'LWNFSE_INSCRICAO_MUNICIPAL deve ter de 1 a 15 caracteres válidos.');
                        }
                    }
                }
            }
        }
    }
    // Ordem das chaves de emitente: a mesma de sempre.
    $r['emitente'] = array();
    foreach (array('regApTribSN', 'enviarInscricaoMunicipal', 'inscricaoMunicipal') as $chaveEmitente) {
        if (array_key_exists($chaveEmitente, $emitente)) {
            $r['emitente'][$chaveEmitente] = $emitente[$chaveEmitente];
        }
    }

    // --- ISSQN de não optante, na ordem do contrato.
    foreach (array('tribISSQN', 'tpImunidade') as $chaveValor) {
        $lido = lwnfse_ler_campo($nota, 'valores.' . $chaveValor);
        if ($lido['erro'] !== null) {
            $novos[] = $lido['erro'];
        } elseif ($lido['informada']) {
            $r['valores'][$chaveValor] = $lido['valor'];
        }
    }
    $lidoTpSusp = lwnfse_ler_campo($nota, 'valores.exigSusp.tpSusp');
    $lidoProcesso = lwnfse_ler_campo($nota, 'valores.exigSusp.nProcesso');
    if ($lidoTpSusp['informada'] || $lidoProcesso['informada']) {
        // O grupo exigSusp do contrato exige os dois campos.
        if (!$lidoTpSusp['informada']) {
            $novos[] = array('campo' => 'valores.exigSusp.tpSusp',
                'mensagem' => 'A suspensão da exigibilidade exige tpSusp e nProcesso juntos: preencha nfstpsusp.');
        } elseif (!$lidoProcesso['informada']) {
            $novos[] = array('campo' => 'valores.exigSusp.nProcesso',
                'mensagem' => 'A suspensão da exigibilidade exige tpSusp e nProcesso juntos: preencha nfsnprocesso.');
        }
        if ($lidoTpSusp['erro'] !== null) {
            $novos[] = $lidoTpSusp['erro'];
        }
        if ($lidoProcesso['erro'] !== null) {
            $novos[] = $lidoProcesso['erro'];
        }
        if ($lidoTpSusp['informada'] && $lidoProcesso['informada']
            && $lidoTpSusp['erro'] === null && $lidoProcesso['erro'] === null) {
            $r['valores']['exigSusp'] = array('tpSusp' => $lidoTpSusp['valor'], 'nProcesso' => $lidoProcesso['valor']);
        }
    }
    // tpRetISSQN informado: issRetido não vai. Retenção da nota (coluna de
    // LWNFSE_COLUNA_RETENCAO) com tpRetISSQN diferente de 2 diverge.
    $lido = lwnfse_ler_campo($nota, 'valores.tpRetISSQN');
    if ($lido['erro'] !== null) {
        $novos[] = $lido['erro'];
    } elseif ($lido['informada']) {
        $r['valores']['tpRetISSQN'] = $lido['valor'];
        $r['omitirIssRetido'] = true;
        if ($issRetido && $lido['valor'] !== 2) {
            $novos[] = array('campo' => 'valores.tpRetISSQN',
                'mensagem' => 'A nota está com ISS retido e nfstpretissqn = ' . $lido['valor']
                    . ': com retenção pelo tomador, tpRetISSQN tem de ser 2. Corrija uma das duas.');
        }
    }

    // --- valores.totTrib. nfstottribformato decide o formato da nota e
    // todos os valores vêm só das colunas da nota, sem misturar com a
    // apiDetalhe. Não se deduz o formato pelas colunas preenchidas.
    $formatoDaNota = lwnfse_campo($nota, 'nfstottribformato');
    if ($formatoDaNota !== null) {
        $r['erros'] = lwnfse_erros_sem($r['erros'], 'valores.totTrib');
        $r['totTrib'] = null;
        $formatoDaNota = (string) $formatoDaNota;
        $grupos = array(
            'pTotTribSN' => array('valores.totTrib.pTotTribSN'),
            'pTotTrib' => array('valores.totTrib.pTotTrib.pTotTribFed', 'valores.totTrib.pTotTrib.pTotTribEst',
                'valores.totTrib.pTotTrib.pTotTribMun'),
            'vTotTrib' => array('valores.totTrib.vTotTrib.vTotTribFed', 'valores.totTrib.vTotTrib.vTotTribEst',
                'valores.totTrib.vTotTrib.vTotTribMun'),
        );
        if (isset($grupos[$formatoDaNota])) {
            $grupo = array();
            $mapa = lwnfse_mapa_campos();
            foreach ($grupos[$formatoDaNota] as $campoTotTrib) {
                $lido = lwnfse_ler_campo($nota, $campoTotTrib);
                if (!$lido['informada']) {
                    $novos[] = array('campo' => $campoTotTrib,
                        'mensagem' => 'Coluna ' . $mapa[$campoTotTrib]['coluna'] . ' é obrigatória com nfstottribformato = '
                            . $formatoDaNota . '.');
                } elseif ($lido['erro'] !== null) {
                    $novos[] = $lido['erro'];
                } else {
                    $partes = explode('.', $campoTotTrib);
                    $grupo[$partes[count($partes) - 1]] = $lido['valor'];
                }
            }
            if (count($grupo) === count($grupos[$formatoDaNota])) {
                $r['totTrib'] = ($formatoDaNota === 'pTotTribSN') ? $grupo : array($formatoDaNota => $grupo);
            }
        } elseif ($formatoDaNota !== 'nenhum') {
            $novos[] = array('campo' => 'valores.totTrib',
                'mensagem' => 'Coluna nfstottribformato aceita pTotTribSN, pTotTrib, vTotTrib ou nenhum.');
        }
    }

    // --- valores.tribFed: piscofins exige o CST; demais campos como lidos.
    $tribFed = array();
    $piscofins = array();
    $algumPisCofins = false;
    $temCst = false;
    foreach (array('CST', 'vBCPisCofins', 'pAliqPis', 'pAliqCofins', 'vPis', 'vCofins', 'tpRetPisCofins') as $chavePis) {
        $lido = lwnfse_ler_campo($nota, 'valores.tribFed.piscofins.' . $chavePis);
        if (!$lido['informada']) {
            continue;
        }
        $algumPisCofins = true;
        if ($chavePis === 'CST') {
            $temCst = true;
        }
        if ($lido['erro'] !== null) {
            $novos[] = $lido['erro'];
        } else {
            $piscofins[$chavePis] = $lido['valor'];
        }
    }
    if ($algumPisCofins && !$temCst) {
        $novos[] = array('campo' => 'valores.tribFed.piscofins.CST',
            'mensagem' => 'O grupo PIS/COFINS exige o CST: preencha nfspiscofinscst.');
    } elseif ($piscofins && isset($piscofins['CST'])) {
        $tribFed['piscofins'] = $piscofins;
    }
    foreach (array('vRetCP', 'vRetIRRF', 'vRetCSLL') as $chaveRet) {
        $lido = lwnfse_ler_campo($nota, 'valores.tribFed.' . $chaveRet);
        if ($lido['erro'] !== null) {
            $novos[] = $lido['erro'];
        } elseif ($lido['informada']) {
            $tribFed[$chaveRet] = $lido['valor'];
        }
    }
    if ($tribFed) {
        $r['tribFed'] = $tribFed;
    }

    // --- ibsCbs. Envio = nfsibscbsenviar; senão LWNFSE_IBSCBS_ENVIAR. Os
    // códigos só vêm da nota. Objeto vazio não vai.
    $lidoIbs = array();
    $algumIbs = false;
    foreach (array('enviar', 'codigoIndicadorOperacao', 'codigoSituacaoTributaria', 'codigoClassificacaoTributaria') as $chaveIbs) {
        $lidoIbs[$chaveIbs] = lwnfse_ler_campo($nota, 'ibsCbs.' . $chaveIbs);
        $algumIbs = $algumIbs || $lidoIbs[$chaveIbs]['informada'];
    }
    if ($algumIbs) {
        $ibsCbs = array();
        if ($lidoIbs['enviar']['informada']) {
            $r['erros'] = lwnfse_erros_sem($r['erros'], 'ibsCbs.enviar');
            if ($lidoIbs['enviar']['erro'] === null) {
                $ibsCbs['enviar'] = $lidoIbs['enviar']['valor'];
            }
        } elseif (is_array($r['ibsCbs']) && array_key_exists('enviar', $r['ibsCbs'])) {
            $ibsCbs['enviar'] = $r['ibsCbs']['enviar'];
        }
        $algumCodigo = false;
        foreach ($lidoIbs as $chaveIbs => $lido) {
            if ($lido['erro'] !== null) {
                $novos[] = $lido['erro'];
            } elseif ($lido['informada'] && $chaveIbs !== 'enviar') {
                $ibsCbs[$chaveIbs] = $lido['valor'];
            }
            if ($lido['informada'] && $chaveIbs !== 'enviar') {
                $algumCodigo = true;
            }
        }
        $cst = $lidoIbs['codigoSituacaoTributaria']['informada'];
        $classificacao = $lidoIbs['codigoClassificacaoTributaria']['informada'];
        if ($cst && !$classificacao) {
            $novos[] = array('campo' => 'ibsCbs.codigoClassificacaoTributaria',
                'mensagem' => 'CST e cClassTrib do IBS/CBS vão juntos: preencha nfsibscbscclasstrib.');
        } elseif ($classificacao && !$cst) {
            $novos[] = array('campo' => 'ibsCbs.codigoSituacaoTributaria',
                'mensagem' => 'CST e cClassTrib do IBS/CBS vão juntos: preencha nfsibscbscst.');
        }
        if ($algumCodigo && isset($ibsCbs['enviar']) && $ibsCbs['enviar'] === false) {
            $novos[] = array('campo' => 'ibsCbs.enviar',
                'mensagem' => 'ibsCbs.enviar false (nfsibscbsenviar ou LWNFSE_IBSCBS_ENVIAR) não pode ir com '
                    . 'código de IBS/CBS na nota. Esvazie um dos dois.');
        }
        $r['ibsCbs'] = $ibsCbs ? $ibsCbs : null;
    }

    // --- intermediário.
    $intermediario = lwnfse_intermediario_da_nota($nota);
    $r['intermediario'] = $intermediario['intermediario'];
    foreach ($intermediario['erros'] as $erroIntermediario) {
        $novos[] = $erroIntermediario;
    }

    foreach ($novos as $erroNovo) {
        $r['erros'][] = $erroNovo;
    }
    return $r;
}

// Intermediário da nota: existe quando a view traz itmid (alias da pessoa
// ligada por nfs_itmpesid). View sem os alias = sem intermediário.
//
// Só formato e estrutura: documento no formato do contrato, sem dígito
// verificador; nome não vazio; e-mail e telefone como no tomador; endereço
// tudo ou nada (o objeto endereco do contrato exige os cinco campos). Não
// exige endereço por tipo de documento nem por retenção, não compara a
// raiz do CNPJ com a do prestador e não confere o país: isso fica com a
// API e a Sefin.
//
// Devolve array('intermediario' => array|null, 'erros' => array).
function lwnfse_intermediario_da_nota($nota)
{
    $r = array('intermediario' => null, 'erros' => array());
    if (lwnfse_campo($nota, 'itmid') === null) {
        return $r;
    }
    $pessoa = lwnfse_pessoa_da_nota($nota, 'itm');
    if (preg_match('/^([0-9]{11}|[0-9A-Z]{12}[0-9]{2})$/', $pessoa['documento']) !== 1) {
        $r['erros'][] = array('campo' => 'intermediario.documento',
            'mensagem' => 'CPF/CNPJ do intermediário ausente ou fora do formato (11 dígitos, ou 14 caracteres com os 2 últimos numéricos).');
    }
    if ($pessoa['nome'] === '') {
        $r['erros'][] = array('campo' => 'intermediario.nome', 'mensagem' => 'Nome do intermediário é obrigatório.');
    }
    if ($pessoa['temEndereco']) {
        if (strlen($pessoa['cep']) !== 8) {
            $r['erros'][] = array('campo' => 'intermediario.endereco.cep', 'mensagem' => 'CEP do intermediário deve ter 8 dígitos.');
        }
        if (strlen($pessoa['codigoMunicipio']) !== 7) {
            $r['erros'][] = array('campo' => 'intermediario.endereco.codigoMunicipio',
                'mensagem' => 'Código IBGE do município do intermediário deve ter 7 dígitos.');
        }
        if ($pessoa['logradouro'] === '' || $pessoa['numero'] === '' || $pessoa['bairro'] === '') {
            $r['erros'][] = array('campo' => 'intermediario.endereco',
                'mensagem' => 'Endereço do intermediário vai completo ou não vai: CEP, logradouro, número, bairro e município.');
        }
    }
    $r['intermediario'] = lwnfse_pessoa_objeto($pessoa);
    return $r;
}

// =====================================================================
// 7. GRAVAÇÃO
// =====================================================================

function lwnfse_erros_em_texto($erros)
{
    $partes = array();
    foreach ((array) $erros as $erro) {
        $campo = isset($erro['campo']) ? $erro['campo'] : '';
        $msg = isset($erro['mensagem']) ? $erro['mensagem'] : '';
        $partes[] = trim($campo === '' ? $msg : $campo . ': ' . $msg);
    }
    return implode(' | ', $partes);
}

// Grava o desfecho em notafiscal. $campos aceita: status (vocabulário do
// sistema), lwstatus (cru da API), notaid, loteid, idoperacao, sucesso,
// codigo, mensagem, json, erros, chave, numero, cancelamento.
function lwnfse_gravar_resultado($lwnfsid, $campos)
{
    lwnfse_log('gravar_resultado: ENTROU para nfsid ' . $lwnfsid, $campos);
    $sets = array('nfsdatahoraevento = ' . lwnfse_agora());
    $texto = array(
        'status' => array('nfsstatus', 255),
        'lwstatus' => array('nfslwstatus', 30),
        'notaid' => array('nfslwnotaid', 36),
        'loteid' => array('nfslwloteid', 36),
        'idoperacao' => array('nfsidoperacao', 64),
        'codigo' => array('nfsapicodigo', 45),
        'mensagem' => array('nfsapimensagem', 0),
        'json' => array('nfsapijson', 0),
        'erros' => array('nfserros', 255),
        'chave' => array('nfschave', 255),
        'numero' => array('nfsnumero', 255),
        'rpsserie' => array('nfsrpsserie', 255),
        'ocorridoem' => array('nfslwocorridoem', 26),
    );
    foreach ($texto as $chave => $def) {
        if (array_key_exists($chave, $campos)) {
            $valor = $campos[$chave];
            if ($valor !== null && $def[1] > 0) {
                $valor = lwnfse_cortar($valor, $def[1]);
            }
            $sets[] = $def[0] . ' = ' . lwnfse_sql($valor);
        }
    }
    if (array_key_exists('sucesso', $campos)) {
        $sets[] = 'nfsapisucesso = ' . lwnfse_sql($campos['sucesso'] ? '1' : '0');
    }
    if (array_key_exists('rpsnumero', $campos)) {
        $sets[] = 'nfsrpsnumero = ' . (is_numeric($campos['rpsnumero']) ? (int) $campos['rpsnumero'] : 'NULL');
    }
    if (array_key_exists('cancelamento', $campos)) {
        $sets[] = 'nfsdtcancelamento = ' . ($campos['cancelamento'] ? lwnfse_agora() : 'NULL');
    }
    $sql = 'UPDATE notafiscal SET ' . implode(', ', $sets) . ' WHERE nfsid = ' . (int) $lwnfsid;
    lwnfse_log('gravar_resultado: SQL montada (' . count($sets) . ' campos)', $sql);
    return lwnfse_db_executar($sql);
}

// =====================================================================
// 8. ENVIO DE LOTE — botão Run
// =====================================================================

// Confere se o item é um NotaRequest montado, não a linha crua da view.
// A API LideraNota recusa todo campo fora do contrato ("Campo não reconhecido"),
// então mandar a linha do banco derruba a nota inteira.
function lwnfse_e_nota_request($item)
{
    return is_array($item)
        && isset($item['idOperacao'], $item['competencia'])
        && isset($item['servico']) && is_array($item['servico'])
        && isset($item['valores']) && is_array($item['valores']);
}

function lwnfse_enviar_lote($cfg, $notas)
{
    $notas = array_values($notas);
    foreach ($notas as $posicao => $item) {
        if (lwnfse_e_nota_request($item)) {
            continue;
        }
        $pista = (is_array($item) && isset($item['nfsid']))
            ? ' Parece a linha crua da notafiscal_vw (nfsid ' . $item['nfsid'] . ').'
            : '';
        return lwnfse_falha('Item ' . $posicao . ' do lote não é um NotaRequest montado.' . $pista
            . ' Passe cada nota por lwnfse_montar_nota() antes de enviar, ou use ' . lwnfse_entrada_registro() . '().',
            null, 'PAYLOAD_NAO_MONTADO');
    }

    lwnfse_log('enviar_lote: ' . count($notas) . ' nota(s) no corpo');
    $json = lwnfse_json(array('notas' => $notas));
    lwnfse_log('enviar_lote: JSON', $json === false ? 'FALHOU: ' . json_last_error_msg() : $json);
    if ($json === false) {
        return lwnfse_falha('Falha ao gerar o JSON do lote (confira o UTF-8 dos textos): ' . json_last_error_msg());
    }
    if (strlen($json) > 5 * 1024 * 1024) {
        return lwnfse_falha('Corpo acima de 5 MB; divida o envio em lotes menores.', null, 'CORPO_ACIMA_DO_LIMITE');
    }
    return lwnfse_chamar_com_retentativa($cfg, 'POST', '/lotes', $json);
}

// Registra as notas selecionadas. $ids aceita array ou "1,2,3".
//
// A emissão é ASSÍNCRONA: o 202 confirma só a recepção e as notas ficam em
// 'Processando'. O desfecho vem por webhook ou por sincronizarNotaFiscalNacional().
//
// Devolve array('ok','mensagem','loteids','enviadas','recusadas','invalidas','itens').
function emitirNotaFiscalNacional($ids, $cfg = null)
{
    $cfg = lwnfse_config($cfg);
    $resultado = array('ok' => false, 'mensagem' => '', 'loteids' => array(),
        'enviadas' => 0, 'recusadas' => 0, 'invalidas' => 0, 'itens' => array());

    lwnfse_log('registrar: ENTROU', array('ids' => $ids, 'cfg' => array_keys((array) $cfg)));
    $notas = lwnfse_carregar_notas($ids, true);
    if (!$notas) {
        lwnfse_log('registrar: SAIU — nenhuma nota pendente');
        $resultado['mensagem'] = 'Nenhuma nota pendente encontrada para os identificadores informados.';
        return $resultado;
    }

    $prontas = array();
    foreach ($notas as $lwnfsid => $nota) {
        $lwstatus = lwnfse_campo($nota, 'nfslwstatus');
        $rejeitada = ($lwstatus === 'rejeitada');
        lwnfse_log('registrar: avaliando nfsid ' . $lwnfsid, array(
            'nfsstatus' => lwnfse_campo($nota, 'nfsstatus'),
            'nfslwstatus' => $lwstatus,
            'nfslwnotaid' => lwnfse_campo($nota, 'nfslwnotaid'),
            'nfsidoperacao' => lwnfse_campo($nota, 'nfsidoperacao'),
            'rejeitada' => $rejeitada ? 'sim' : 'nao',
        ));

        // pendente_intervencao NUNCA é reenviada: a DPS pode estar registrada
        // na Sefin e sairiam duas NFS-e para a mesma contribuição.
        if ($lwstatus === 'pendente_intervencao') {
            $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => $lwstatus, 'notaid' => lwnfse_campo($nota, 'nfslwnotaid'),
                'mensagem' => 'Aguardando o operador técnico da API LideraNota; não reenviar. Use a sincronização.');
            continue;
        }
        // Já enviada e não rejeitada: nada a fazer além de sincronizar.
        if (lwnfse_campo($nota, 'nfslwnotaid') !== null && !$rejeitada) {
            $resultado['itens'][$lwnfsid] = array('ok' => true, 'status' => $lwstatus,
                'notaid' => $nota['nfslwnotaid'], 'mensagem' => 'Já enviada à API LideraNota; use a sincronização.');
            continue;
        }
        $montada = lwnfse_montar_nota($nota, $cfg);
        lwnfse_log('registrar: montagem de ' . $lwnfsid
            . ($montada['ok'] ? ' OK (' . $montada['idOperacao'] . ')' : ' INVALIDA'),
            $montada['ok'] ? $montada['nota'] : $montada['erros']);
        if (!$montada['ok']) {
            $texto = lwnfse_erros_em_texto($montada['erros']);
            $resultado['invalidas']++;
            $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => null, 'notaid' => null, 'mensagem' => $texto);
            lwnfse_gravar_resultado($lwnfsid, array('status' => 'Erro', 'sucesso' => false,
                'codigo' => 'VALIDACAO_LOCAL', 'mensagem' => $texto, 'erros' => $texto));
            continue;
        }
        if ($rejeitada) {
            // Tentativa nova: zera o vínculo com a nota rejeitada, senão o
            // envio seguinte cairia no desvio "já enviada" acima. O notaId
            // antigo continua consultável em GET /notas?idOperacao= com o
            // idOperacao da tentativa anterior, que é reconstruível.
            lwnfse_gravar_resultado($lwnfsid, array('notaid' => null, 'loteid' => null));
        }
        $prontas[] = array('nfsid' => $lwnfsid, 'idOperacao' => $montada['idOperacao'], 'nota' => $montada['nota']);
    }

    if (!$prontas) {
        $resultado['mensagem'] = 'Nenhuma nota apta ao envio: ' . $resultado['invalidas'] . ' com dados inválidos.';
        return $resultado;
    }

    $limite = (int) lwnfse_cfg($cfg, 'LWNFSE_LOTE_MAXIMO', 500);
    if ($limite < 1 || $limite > 500) {
        $limite = 500;
    }

    foreach (array_chunk($prontas, $limite) as $lote) {
        $payload = array();
        foreach ($lote as $item) {
            $payload[] = $item['nota'];
        }
        $r = lwnfse_enviar_lote($cfg, $payload);
        lwnfse_log('registrar: resposta do envio', array(
            'ok' => $r['ok'] ? 'sim' : 'nao', 'status' => $r['status'],
            'codigo' => $r['codigo'], 'mensagem' => $r['mensagem'],
        ));

        if (!$r['ok']) {
            // Nenhuma nota do lote foi recebida.
            $transitoria = lwnfse_transitoria($r);
            foreach ($lote as $item) {
                $resultado['itens'][$item['nfsid']] = array('ok' => false, 'status' => null,
                    'notaid' => null, 'mensagem' => $r['mensagem']);
                lwnfse_gravar_resultado($item['nfsid'], array(
                    'status' => 'Erro', 'sucesso' => false,
                    'codigo' => $r['codigo'] !== null ? $r['codigo'] : ($transitoria ? 'FALHA_TRANSITORIA' : 'FALHA_ENVIO'),
                    'mensagem' => $r['mensagem'],
                    'erros' => lwnfse_erros_em_texto($r['campos']),
                ));
            }
            if ($r['codigo'] === 'TABELAS_OFICIAIS_INDISPONIVEIS') {
                // Nenhuma nota foi gravada e nenhum idOperacao avançou:
                // reenviar o mesmo lote depois do prazo é seguro.
                $resultado['mensagem'] = 'Tabelas oficiais da NFS-e indisponíveis na API LideraNota; '
                    . 'nenhuma nota foi enviada. Repita o mesmo lote em '
                    . ($r['retryafter'] !== null ? $r['retryafter'] . ' segundos' : 'alguns minutos') . '.';
            } elseif ($r['codigo'] === 'LIMITE_REQUISICOES_EXCEDIDO') {
                $resultado['mensagem'] = 'Limite de requisições da API LideraNota atingido; '
                    . 'nenhuma nota foi enviada. Repita em '
                    . ($r['retryafter'] !== null ? $r['retryafter'] . ' segundos' : 'um minuto') . '.';
            } elseif ($transitoria) {
                // A resposta pode ter se perdido e as notas terem sido gravadas.
                // Reenviar o MESMO lote é seguro (mesmo idOperacao).
                $resultado['mensagem'] = 'Falha transitória no envio. Reexecute o botão: o reenvio do mesmo lote não duplica notas.';
            }
            continue;
        }

        $corpo = $r['dados'];
        $loteId = isset($corpo['loteId']) ? $corpo['loteId'] : null;
        if ($loteId) {
            $resultado['loteids'][] = $loteId;
        }
        $retornos = (isset($corpo['notas']) && is_array($corpo['notas'])) ? $corpo['notas'] : array();

        // notas[] vem NA MESMA ORDEM do envio: relacionar por posição.
        lwnfse_log('registrar: loteId ' . $loteId . ' com '
            . count($retornos) . ' retorno(s) para ' . count($lote) . ' envio(s)', $retornos);

        foreach ($lote as $posicao => $item) {
            $lwnfsid = $item['nfsid'];
            if (!isset($retornos[$posicao])) {
                lwnfse_log('registrar: SEM retorno na posicao ' . $posicao . ' (nfsid ' . $lwnfsid . ')');
                $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => null, 'notaid' => null,
                    'mensagem' => 'A API LideraNota não devolveu resultado para esta posição do lote.');
                continue;
            }
            $ret = $retornos[$posicao];

            lwnfse_log('registrar: retorno da posicao ' . $posicao . ' (nfsid ' . $lwnfsid . ')', $ret);

            if (!empty($ret['aceita'])) {
                $statusApi = isset($ret['status']) ? $ret['status'] : 'recebida';
                lwnfse_log('registrar: ACEITA nfsid ' . $lwnfsid . ' -> vai gravar');
                $msg = !empty($ret['existente']) ? 'Já recebida anteriormente (idempotência).' : 'Recebida pela API LideraNota.';
                $resultado['enviadas']++;
                $resultado['itens'][$lwnfsid] = array('ok' => true, 'status' => $statusApi,
                    'notaid' => isset($ret['id']) ? $ret['id'] : null, 'mensagem' => $msg);
                lwnfse_gravar_resultado($lwnfsid, array(
                    'status' => lwnfse_status_sistema($statusApi, $cfg),
                    'lwstatus' => $statusApi,
                    'notaid' => isset($ret['id']) ? $ret['id'] : null,
                    'loteid' => $loteId, 'idoperacao' => $item['idOperacao'],
                    'sucesso' => true, 'codigo' => null, 'mensagem' => $msg,
                    'json' => lwnfse_json($ret), 'erros' => null,
                ));
            } else {
                // aceita:false — NÃO foi gravada. Corrigir e reenviar com o MESMO idOperacao.
                $texto = lwnfse_erros_em_texto(isset($ret['erros']) ? $ret['erros'] : array());
                $resultado['recusadas']++;
                $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => null, 'notaid' => null, 'mensagem' => $texto);
                lwnfse_gravar_resultado($lwnfsid, array(
                    'status' => 'Erro', 'sucesso' => false, 'codigo' => 'RECUSADA_NA_RECEPCAO',
                    'mensagem' => $texto, 'erros' => $texto,
                    'json' => lwnfse_json($ret), 'loteid' => $loteId,
                ));
            }
        }
    }

    $resultado['ok'] = $resultado['enviadas'] > 0;
    if ($resultado['mensagem'] === '') {
        $resultado['mensagem'] = $resultado['enviadas'] . ' nota(s) recebida(s) pela API LideraNota; '
            . $resultado['recusadas'] . ' recusada(s) na recepção; '
            . $resultado['invalidas'] . ' bloqueada(s) na validação local. '
            . 'A autorização é assíncrona: acompanhe pela sincronização ou pelo webhook.';
    }
    return $resultado;
}

// =====================================================================
// 9. SINCRONIZAÇÃO DE STATUS
// =====================================================================

function lwnfse_consultar_nota($cfg, $notaId)
{
    return lwnfse_chamar($cfg, 'GET', '/notas/' . rawurlencode($notaId), null, 30);
}

function lwnfse_consultar_por_id_operacao($cfg, $idOperacao)
{
    return lwnfse_chamar($cfg, 'GET', '/notas?idOperacao=' . rawurlencode($idOperacao), null, 30);
}

function lwnfse_consultar_lote($cfg, $loteId)
{
    return lwnfse_chamar($cfg, 'GET', '/lotes/' . rawurlencode($loteId), null, 60);
}

// Traduz um objeto Nota da API nos campos de gravação.
function lwnfse_campos_da_nota($api, $cfg)
{
    $statusApi = isset($api['status']) ? $api['status'] : null;
    $campos = array(
        'status' => lwnfse_status_sistema($statusApi, $cfg),
        'lwstatus' => $statusApi,
        'notaid' => isset($api['id']) ? $api['id'] : null,
        'loteid' => isset($api['loteId']) ? $api['loteId'] : null,
        'idoperacao' => isset($api['idOperacao']) ? $api['idOperacao'] : null,
        'json' => lwnfse_json($api),
    );
    if (isset($api['serie'])) {
        $campos['rpsserie'] = $api['serie'];
    }
    if (isset($api['numeroDps'])) {
        $campos['rpsnumero'] = $api['numeroDps'];
    }

    // IBS/CBS calculado pela Sefin. Chaves informativas: lwnfse_gravar_resultado
    // só olha as que conhece, então estas não vão para o SQL. A ausência do
    // grupo NÃO é erro e não muda o status fiscal da nota.
    $ibs = lwnfse_analisar_ibscbs($api);
    $campos['ibsCbs'] = $ibs;
    $campos['cobrancaPendente'] = $ibs['cobrancaPendente'];

    // Fonte de cada dado fiscal (nota ou cadastro). Informativa, como a de
    // IBS/CBS: não vai para o SQL (já fica em nfsapijson). Ausente em nota
    // recebida antes da versão que a introduziu.
    $campos['fonteDadosFiscais'] = lwnfse_fonte_dados_fiscais($api);

    if ($statusApi === 'autorizada' || $statusApi === 'cancelamento_solicitado'
        || $statusApi === 'cancelada' || $statusApi === 'substituida') {
        $campos['sucesso'] = true;
        $campos['codigo'] = null;
        $campos['erros'] = null;
        $campos['mensagem'] = 'NFS-e ' . $statusApi . '.';
        // A original mantém XML, links e DANFSe (com a marca "SUBSTITUÍDA"),
        // então número e chave continuam valendo. O que o operador precisa
        // é a referência para a substituta.
        if ($statusApi === 'substituida' && isset($api['substituidaPor']) && is_array($api['substituidaPor'])) {
            $sub = $api['substituidaPor'];
            $campos['mensagem'] .= ' Substituída por notaId '
                . (isset($sub['notaId']) ? $sub['notaId'] : '?')
                . (isset($sub['chaveAcesso']) ? ', chave ' . $sub['chaveAcesso'] : '')
                . '. A original não aceita cancelamento nem nova substituição.';
        }
        if (isset($api['numeroNfse'])) {
            $campos['numero'] = $api['numeroNfse'];
        }
        if (isset($api['chaveAcesso'])) {
            $campos['chave'] = $api['chaveAcesso'];
        }
        if ($statusApi === 'cancelada') {
            $campos['cancelamento'] = true;
        }
    } elseif ($statusApi === 'rejeitada') {
        $codigo = isset($api['erro']['codigo']) ? $api['erro']['codigo'] : 'REJEICAO_SEM_CODIGO';
        $msg = isset($api['erro']['mensagem']) ? $api['erro']['mensagem'] : 'Rejeitada sem mensagem.';
        $campos['sucesso'] = false;
        $campos['codigo'] = $codigo;
        // Reemitir exige idOperacao NOVO: gerar outra linha em notafiscal.
        $campos['mensagem'] = $msg . ' [Reemissão exige nota nova: o idOperacao precisa ser outro.]';
        $campos['erros'] = $codigo . ': ' . $msg;
    } elseif ($statusApi === 'pendente_intervencao') {
        // NÃO reenviar com outro idOperacao: a DPS pode estar registrada na Sefin.
        $campos['sucesso'] = false;
        $campos['codigo'] = 'PENDENTE_INTERVENCAO';
        $campos['mensagem'] = 'Aguardando o operador técnico da API LideraNota. Não reenviar; continuar consultando.';
    } else {
        $campos['sucesso'] = true;
        $campos['mensagem'] = 'Em processamento na API LideraNota (' . $statusApi . ').';
    }

    $campos['mensagem'] = lwnfse_ibscbs_anexar(
        isset($campos['mensagem']) ? $campos['mensagem'] : '', $ibs);
    return $campos;
}

// Lê fonteDadosFiscais de uma Nota da API, de forma defensiva.
//
// Devolve array plano 'grupo.campo' => 'nota'|'cadastro' (ex.:
// 'emitente.regApTribSN' => 'cadastro'), ou array() quando o campo está
// ausente, é null ou veio fora do formato (nota anterior à versão, objeto
// parcial). Nunca gera aviso nem erro: só informa.
function lwnfse_fonte_dados_fiscais($api)
{
    $fontes = array();
    if (!is_array($api) || !isset($api['fonteDadosFiscais']) || !is_array($api['fonteDadosFiscais'])) {
        return $fontes;
    }
    foreach ($api['fonteDadosFiscais'] as $grupo => $itens) {
        if (!is_string($grupo) || !is_array($itens)) {
            continue;
        }
        foreach ($itens as $campo => $fonte) {
            if (is_string($campo) && ($fonte === 'nota' || $fonte === 'cadastro')) {
                $fontes[$grupo . '.' . $campo] = $fonte;
            }
        }
    }
    return $fontes;
}

// Lê fonteDadosFiscais a partir do nfsapijson já gravado na nota, sem ir à
// API. Mesmo padrão de lwnfse_ibscbs_da_nota().
function lwnfse_fonte_dados_fiscais_da_nota($nota)
{
    $json = lwnfse_campo($nota, 'nfsapijson', null);
    $api = is_array($json) ? $json : json_decode((string) $json, true);
    if (is_array($api) && isset($api['nota']) && is_array($api['nota'])) {
        $api = $api['nota'];
    }
    return lwnfse_fonte_dados_fiscais($api);
}

// Atualiza o status das notas. Use num botão "Atualizar status" e numa tarefa
// agendada (intervalo de minutos, nunca laço contínuo). Indispensável para
// pendente_intervencao, que NÃO gera webhook.
//
// Agrupa por loteId e consulta o LOTE inteiro numa requisição: sincronizar
// 300 notas custa 1 chamada, não 300 — o limite da API LideraNota é 60 req/min por token.
function sincronizarNotaFiscalNacional($ids, $cfg = null)
{
    $cfg = lwnfse_config($cfg);
    $resultado = array('ok' => false, 'mensagem' => '', 'atualizadas' => 0, 'itens' => array());
    $notas = lwnfse_carregar_notas($ids, false);
    if (!$notas) {
        $resultado['mensagem'] = 'Nenhuma nota encontrada para os identificadores informados.';
        return $resultado;
    }

    $pausa = (int) lwnfse_cfg($cfg, 'LWNFSE_PAUSA_MICROSSEGUNDOS', 250000);
    $porLote = array();   // loteId => array(nfsid => idOperacao)
    $avulsas = array();   // nfsid => nota

    foreach ($notas as $lwnfsid => $nota) {
        $loteId = lwnfse_campo($nota, 'nfslwloteid');
        $idOp = lwnfse_campo($nota, 'nfsidoperacao');
        if ($loteId !== null && $idOp !== null) {
            $porLote[$loteId][$lwnfsid] = $idOp;
        } elseif (lwnfse_campo($nota, 'nfslwnotaid') !== null || $idOp !== null) {
            $avulsas[$lwnfsid] = $nota;
        } else {
            $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => null, 'mensagem' => 'Nota ainda não enviada à API LideraNota.');
        }
    }

    // --- Consulta por lote ---
    foreach ($porLote as $loteId => $doLote) {
        $r = lwnfse_consultar_lote($cfg, $loteId);
        if (!$r['ok']) {
            if ($r['codigo'] === 'LIMITE_REQUISICOES_EXCEDIDO') {
                $resultado['mensagem'] = 'Limite de requisições da API LideraNota atingido; repita em ' . $r['retryafter'] . 's.';
                break;
            }
            // Cai para a consulta individual.
            foreach ($doLote as $lwnfsid => $idOp) {
                $avulsas[$lwnfsid] = $notas[$lwnfsid];
            }
            continue;
        }
        $porIdOperacao = array();
        $lista = (isset($r['dados']['notas']) && is_array($r['dados']['notas'])) ? $r['dados']['notas'] : array();
        foreach ($lista as $api) {
            if (isset($api['idOperacao'])) {
                $porIdOperacao[$api['idOperacao']] = $api;
            }
        }
        foreach ($doLote as $lwnfsid => $idOp) {
            if (!isset($porIdOperacao[$idOp])) {
                // Reenvio fica ligado ao lote original: consultar individualmente.
                $avulsas[$lwnfsid] = $notas[$lwnfsid];
                continue;
            }
            $campos = lwnfse_campos_da_nota($porIdOperacao[$idOp], $cfg);
            lwnfse_gravar_resultado($lwnfsid, $campos);
            $resultado['atualizadas']++;
            $resultado['itens'][$lwnfsid] = array('ok' => true, 'status' => $campos['lwstatus'], 'mensagem' => $campos['mensagem']);
        }
        usleep($pausa);
    }

    // --- Consulta individual (sem lote, ou não encontradas no lote) ---
    foreach ($avulsas as $lwnfsid => $nota) {
        if (isset($resultado['itens'][$lwnfsid]) && $resultado['itens'][$lwnfsid]['ok']) {
            continue;
        }
        if (lwnfse_campo($nota, 'nfslwnotaid') !== null) {
            $r = lwnfse_consultar_nota($cfg, $nota['nfslwnotaid']);
        } else {
            $r = lwnfse_consultar_por_id_operacao($cfg, $nota['nfsidoperacao']);
        }
        usleep($pausa);

        if (!$r['ok']) {
            if ($r['codigo'] === 'LIMITE_REQUISICOES_EXCEDIDO') {
                $resultado['mensagem'] = 'Limite de requisições da API LideraNota atingido; repita em ' . $r['retryafter'] . 's.';
                break;
            }
            if ($r['codigo'] === 'NOTA_NAO_ENCONTRADA') {
                // Envio com resposta perdida: não chegou a ser gravada.
                $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => null,
                    'mensagem' => 'Não recebida pela API LideraNota; reenvie com o mesmo idOperacao.');
                lwnfse_gravar_resultado($lwnfsid, array('sucesso' => false, 'codigo' => 'NOTA_NAO_ENCONTRADA',
                    'mensagem' => 'Não localizada na API LideraNota; reenviar com o mesmo idOperacao.'));
            } else {
                $resultado['itens'][$lwnfsid] = array('ok' => false, 'status' => null, 'mensagem' => $r['mensagem']);
            }
            continue;
        }

        $campos = lwnfse_campos_da_nota($r['dados'], $cfg);
        lwnfse_gravar_resultado($lwnfsid, $campos);
        $resultado['atualizadas']++;
        $resultado['itens'][$lwnfsid] = array('ok' => true, 'status' => $campos['lwstatus'], 'mensagem' => $campos['mensagem']);
    }

    $resultado['ok'] = $resultado['atualizadas'] > 0;
    if ($resultado['mensagem'] === '') {
        $resultado['mensagem'] = $resultado['atualizadas'] . ' nota(s) atualizada(s).';
    }
    return $resultado;
}

// =====================================================================
// 9.5 NOME DE ARQUIVO DOS DOCUMENTOS
//
// Padrao:
//   NFS <AAAA><numero com 6 digitos> - <DDMMAAAA> - <NOME DO CLIENTE>.<ext>
//   NFS 2026000305 - 29102026 - CLIENTE EXEMPLO LTDA.pdf
//
// Ano e data saem da MESMA data de emissao, entao nunca se contradizem.
// =====================================================================

// Data de emissao da nota, como 'AAAA-MM-DD' no fuso local.
//
// A NFS-e nao tem coluna de data de emissao: o instante da autorizacao vem
// da API em autorizadaEm e fica guardado dentro de nfsapijson. Daqui sai em
// UTC ('...Z'), e precisa virar hora local, senao toda nota autorizada
// depois das 21h aparece com a data do dia seguinte.
//
// Ordem das fontes: autorizadaEm do JSON, nfsdatahoraevento da linha, hoje.
function lwnfse_data_emissao($nota, $cfg = null)
{
    $tz = ($cfg === null) ? '' : (string) lwnfse_cfg($cfg, 'LWNFSE_TIMEZONE', '');
    if ($tz === '') {
        // Padrao desta biblioteca: a NFS-e Nacional e brasileira e a API
        // sempre devolve UTC, entao a conversao vale mesmo onde o banco e
        // local e LWNFSE_TIMEZONE nao foi configurada.
        $tz = 'America/Sao_Paulo';
    }

    $iso = null;
    $json = lwnfse_campo($nota, 'nfsapijson');
    if ($json !== null) {
        $dados = json_decode((string) $json, true);
        if (is_array($dados) && isset($dados['autorizadaEm']) && is_string($dados['autorizadaEm'])) {
            $iso = $dados['autorizadaEm'];
        }
    }
    if ($iso === null) {
        // Reserva: o ultimo evento aplicado. Ja esta no fuso do banco, entao
        // entra sem conversao.
        $evento = lwnfse_campo($nota, 'nfsdatahoraevento');
        if ($evento !== null) {
            $d = substr((string) $evento, 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                return $d;
            }
        }
    }

    try {
        $d = ($iso !== null) ? new DateTime($iso) : new DateTime('now');
        $d->setTimezone(new DateTimeZone($tz));
    } catch (Exception $e) {
        return date('Y-m-d');
    }
    return $d->format('Y-m-d');
}

// Deixa um texto utilizavel como nome de arquivo.
//
// Tira o que Windows, macOS e Linux recusam, tira os caracteres de controle
// e junta espacos repetidos. Nao transforma acentos: eles vao no
// filename* em UTF-8, e o filename simples recebe a versao sem acento.
function lwnfse_nome_seguro($texto, $max = 60)
{
    $texto = (string) $texto;
    $texto = lwnfse_preg('/[\x{0000}-\x{001F}\x{007F}]/u', '', $texto);
    $texto = lwnfse_preg('#[/\\:*?"<>|]#', ' ', $texto);
    $texto = lwnfse_preg('/\s+/', ' ', $texto);
    $texto = trim($texto, " .\t");
    if ($max > 0) {
        $texto = lwnfse_cortar($texto, $max);
        $texto = trim($texto, " .");
    }
    return $texto;
}

// Versao ASCII, para o filename simples do Content-Disposition.
function lwnfse_nome_ascii($texto)
{
    $de = array('á','à','ã','â','ä','é','è','ê','ë','í','ì','î','ï',
                'ó','ò','õ','ô','ö','ú','ù','û','ü','ç','ñ',
                'Á','À','Ã','Â','Ä','É','È','Ê','Ë','Í','Ì','Î','Ï',
                'Ó','Ò','Õ','Ô','Ö','Ú','Ù','Û','Ü','Ç','Ñ');
    $para = array('a','a','a','a','a','e','e','e','e','i','i','i','i',
                  'o','o','o','o','o','u','u','u','u','c','n',
                  'A','A','A','A','A','E','E','E','E','I','I','I','I',
                  'O','O','O','O','O','U','U','U','U','C','N');
    $texto = str_replace($de, $para, (string) $texto);
    // O que sobrar fora de ASCII imprimivel sai.
    return lwnfse_preg('/[^\x20-\x7E]/', '', $texto);
}

// Nome do arquivo de uma nota, sem extensao.
//
// $nota e uma linha de notafiscal_vw (precisa de nfsnumero, nfsapijson e
// pesnome). Sem numero — nota ainda nao autorizada — usa o nfsid, para o
// arquivo nunca sair com 000000 e se confundir com outro.
function lwnfse_nome_arquivo_nota($nota, $cfg = null)
{
    $numero = lwnfse_campo($nota, 'nfsnumero');
    $numero = ($numero === null) ? '' : lwnfse_preg('/\D/', '', (string) $numero);

    $data = lwnfse_data_emissao($nota, $cfg);          // AAAA-MM-DD
    $ano = substr($data, 0, 4);
    $ddmmaaaa = substr($data, 8, 2) . substr($data, 5, 2) . $ano;

    if ($numero === '') {
        $lwnfsid = lwnfse_campo($nota, 'nfsid');
        $nome = 'NFS ' . $ano . 'SN' . str_pad((string) (int) $lwnfsid, 6, '0', STR_PAD_LEFT);
    } else {
        $nome = 'NFS ' . $ano . str_pad($numero, 6, '0', STR_PAD_LEFT);
    }
    $nome .= ' - ' . $ddmmaaaa;

    $cliente = lwnfse_nome_seguro(lwnfse_campo($nota, 'pesnome', ''));
    if ($cliente !== '') {
        $nome .= ' - ' . $cliente;
    }
    return lwnfse_nome_seguro($nome, 120);
}

// Monta o cabecalho Content-Disposition com o nome em ASCII e em UTF-8.
// Navegador antigo le o filename simples; o atual prefere o filename*.
function lwnfse_content_disposition($disposicao, $nomeComExtensao)
{
    $ascii = lwnfse_nome_ascii($nomeComExtensao);
    if ($ascii === '') {
        $ascii = 'documento';
    }
    $ascii = str_replace('"', '', $ascii);
    return $disposicao . '; filename="' . $ascii . '"; '
         . "filename*=UTF-8''" . rawurlencode($nomeComExtensao);
}

// =====================================================================
// 10. DOWNLOAD DE XML E DANFSE
// =====================================================================

function lwnfse_baixar_xml($cfg, $notaId)
{
    return lwnfse_chamar($cfg, 'GET', '/notas/' . rawurlencode($notaId) . '/xml', null, 60);
}

// DANFSe é gerado sob demanda; pode devolver 503 com Retry-After.
function lwnfse_baixar_danfse($cfg, $notaId)
{
    return lwnfse_chamar($cfg, 'GET', '/notas/' . rawurlencode($notaId) . '/danfse', null, 120);
}

// Substitui getNotaPDF(): devolve os bytes do PDF ou null.
function getNotaPDFNacional($notaId, $cfg)
{
    $r = lwnfse_baixar_danfse($cfg, $notaId);
    return $r['ok'] ? $r['corpo'] : null;
}

// Baixa XML e DANFSe e grava em notafiscal (nfsxml texto, nfspdf base64).
// Só para nota autorizada, cancelamento_solicitado ou cancelada.
function baixarDocumentosNotaFiscalNacional($ids, $cfg = null)
{
    $cfg = lwnfse_config($cfg);
    $resultado = array('ok' => false, 'mensagem' => '', 'baixadas' => 0, 'itens' => array());
    $notas = lwnfse_carregar_notas($ids, false);
    if (!$notas) {
        $resultado['mensagem'] = 'Nenhuma nota encontrada para os identificadores informados.';
        return $resultado;
    }
    $comPdf = (string) lwnfse_cfg($cfg, 'LWNFSE_BAIXAR_DANFSE', '1') === '1';
    $pausa = (int) lwnfse_cfg($cfg, 'LWNFSE_PAUSA_MICROSSEGUNDOS', 250000);

    foreach ($notas as $lwnfsid => $nota) {
        if (lwnfse_campo($nota, 'nfslwnotaid') === null) {
            $resultado['itens'][$lwnfsid] = array('ok' => false, 'mensagem' => 'Nota ainda não enviada à API LideraNota.');
            continue;
        }
        $notaId = $nota['nfslwnotaid'];

        $rx = lwnfse_baixar_xml($cfg, $notaId);
        usleep($pausa);
        if (!$rx['ok']) {
            $resultado['itens'][$lwnfsid] = array('ok' => false,
                'mensagem' => ($rx['codigo'] === 'NOTA_NAO_AUTORIZADA') ? 'Ainda sem XML: aguarde a autorização.' : $rx['mensagem']);
            continue;
        }
        $sets = array('nfsxml = ' . lwnfse_sql($rx['corpo']));
        $aviso = 'Documentos gravados.';

        if ($comPdf) {
            $rp = lwnfse_baixar_danfse($cfg, $notaId);
            usleep($pausa);
            if ($rp['ok']) {
                $sets[] = 'nfspdf = ' . lwnfse_sql(base64_encode($rp['corpo']));
            } elseif ($rp['codigo'] === 'DANFSE_INDISPONIVEL_TEMPORARIAMENTE') {
                $aviso = 'XML gravado; DANFSe indisponível, repita depois de ' . $rp['retryafter'] . 's.';
            } else {
                $aviso = 'XML gravado; DANFSe falhou: ' . $rp['mensagem'];
            }
        }

        lwnfse_db_executar('UPDATE notafiscal SET ' . implode(', ', $sets) . ' WHERE nfsid = ' . (int) $lwnfsid);
        $resultado['baixadas']++;
        $resultado['itens'][$lwnfsid] = array('ok' => true, 'mensagem' => $aviso);
    }

    $resultado['ok'] = $resultado['baixadas'] > 0;
    $resultado['mensagem'] = $resultado['baixadas'] . ' nota(s) com documentos gravados.';
    return $resultado;
}

// =====================================================================
// 10.5 WEBHOOK
// =====================================================================

// Ordem de avanço dos status. Serve para um webhook atrasado não sobrescrever
// um desfecho mais novo: as entregas podem chegar fora de ordem.
function lwnfse_rank_status($statusApi)
{
    $ordem = array(
        'recebida' => 1, 'pronta' => 2, 'enviada' => 3,
        'pendente_intervencao' => 4,
        'rejeitada' => 5, 'autorizada' => 5,
        'cancelamento_solicitado' => 6,
        // Desfechos finais, mesma posição: a nota não anda mais.
        'cancelada' => 7, 'substituida' => 7,
    );
    return isset($ordem[$statusApi]) ? $ordem[$statusApi] : 0;
}

// Localiza a linha de notafiscal pelo notaId ou, na falta dele, pelo idOperacao.
function lwnfse_achar_nota($notaId, $idOperacao)
{
    $onde = array();
    if ($notaId !== null && $notaId !== '') {
        $onde[] = 'nfslwnotaid = ' . lwnfse_sql($notaId);
    }
    if ($idOperacao !== null && $idOperacao !== '') {
        $onde[] = 'nfsidoperacao = ' . lwnfse_sql($idOperacao);
    }
    if (!$onde) {
        return null;
    }
    $sql = 'SELECT nfsid, nfslwstatus, nfsidoperacao, nfslwocorridoem FROM notafiscal WHERE '
         . implode(' OR ', $onde) . ' LIMIT 1';
    lwnfse_log('webhook: busca da nota', $sql);
    foreach (lwnfse_db_consultar($sql) as $linha) {
        if (is_array($linha) && isset($linha['nfsid'])) {
            return $linha;
        }
    }
    return null;
}

// Extrai o nfsid de dentro do idOperacao: 'LW-NFS-802-2' => 802.
// Resgate para nota cuja linha ficou sem nfslwnotaid e sem nfsidoperacao
// (envio cuja gravação se perdeu). Devolve null se o formato não bater.
function lwnfse_nfsid_do_id_operacao($idOperacao, $cfg)
{
    $prefixo = (string) lwnfse_cfg($cfg, 'LWNFSE_PREFIXO_ID_OPERACAO', 'LW-NFS-');
    $idOperacao = (string) $idOperacao;
    if ($prefixo === '' || strpos($idOperacao, $prefixo) !== 0) {
        return null;
    }
    $resto = substr($idOperacao, strlen($prefixo));
    $partes = explode('-', $resto);
    return ctype_digit($partes[0]) ? (int) $partes[0] : null;
}

// Lê o token que a API LideraNota envia no cabeçalho X-Lwnfse-Token.
//
// O PHP normaliza cabeçalhos para HTTP_ + maiúsculas com underscore, então
// X-Lwnfse-Token vira $_SERVER['HTTP_X_LWNFSE_TOKEN']. Em alguns Apache com
// FastCGI o cabeçalho não chega ao $_SERVER; por isso o apoio no
// getallheaders(), e por isso a comparação do nome é sem diferenciar caixa.
function lwnfse_token_do_cabecalho()
{
    if (isset($_SERVER['HTTP_X_LWNFSE_TOKEN'])) {
        return $_SERVER['HTTP_X_LWNFSE_TOKEN'];
    }
    if (function_exists('getallheaders')) {
        $cabecalhos = getallheaders();
        if (is_array($cabecalhos)) {
            foreach ($cabecalhos as $nome => $valor) {
                if (strcasecmp($nome, 'X-Lwnfse-Token') === 0) {
                    return $valor;
                }
            }
        }
    }
    // Sem o cabeçalho não dá para autenticar: devolve string vazia, que a
    // conferência recusa. Nunca devolva null aqui, porque null faz
    // aplicarWebhookNotaFiscalNacional() PULAR a verificação.
    return '';
}

// Aplica um evento de webhook em notafiscal.
//
// $corpo — corpo cru da requisição (file_get_contents('php://input')) ou o
//          array já decodificado.
// $token — valor recebido no cabeçalho de autenticação. Passe-o para que a
//          função confira contra LWNFSE_TOKEN_WEBHOOK; null pula a conferência.
//
// Reaplicar o mesmo evento é inofensivo, porque o UPDATE é idempotente.
// Evento atrasado, que traria status ANTERIOR ao já gravado, é ignorado.
function aplicarWebhookNotaFiscalNacional($corpo, $cfg = null, $token = null)
{
    $cfg = lwnfse_config($cfg);
    $resultado = array('ok' => false, 'mensagem' => '', 'nfsid' => null,
        'tipo' => null, 'status' => null);

    if ($token !== null) {
        $esperado = (string) lwnfse_cfg($cfg, 'LWNFSE_TOKEN_WEBHOOK', '');
        // hash_equals compara em tempo constante: não dá para descobrir o
        // token caractere a caractere cronometrando as respostas.
        $confere = function_exists('hash_equals')
            ? hash_equals($esperado, (string) $token)
            : ($esperado === (string) $token);
        if ($esperado === '' || !$confere) {
            $resultado['mensagem'] = 'Token de webhook inválido.';
            return $resultado;
        }
    }

    $evento = is_array($corpo) ? $corpo : json_decode((string) $corpo, true);
    if (!is_array($evento) || !isset($evento['nota']) || !is_array($evento['nota'])) {
        $resultado['mensagem'] = 'Corpo do webhook sem o objeto "nota".';
        return $resultado;
    }
    $nota = $evento['nota'];
    // O TIPO do evento manda. O status da nota sozinho não distingue uma
    // autorização de um cancelamento rejeitado ou de um andamento de
    // análise fiscal: os três chegam com status 'autorizada'.
    $tipo = isset($evento['tipo']) ? (string) $evento['tipo'] : '';
    $resultado['tipo'] = $tipo !== '' ? $tipo : null;
    $statusApi = isset($nota['status']) ? $nota['status'] : $resultado['tipo'];
    if ($tipo === '') {
        // Evento antigo, sem o campo: cai no status, como a versão anterior.
        $tipo = (string) $statusApi;
    }
    $nota['status'] = $statusApi;
    $resultado['status'] = $statusApi;
    lwnfse_log('webhook: evento recebido', $evento);

    $idOperacao = isset($nota['idOperacao']) ? $nota['idOperacao'] : null;
    $linha = lwnfse_achar_nota(isset($nota['id']) ? $nota['id'] : null, $idOperacao);

    if ($linha === null && $idOperacao !== null) {
        // Resgate: o idOperacao carrega o nfsid. Só adota a linha se ela ainda
        // não tiver idOperacao gravado — do contrário seria uma nota que já
        // está em outra tentativa, e o evento aqui é de uma anterior.
        $derivado = lwnfse_nfsid_do_id_operacao($idOperacao, $cfg);
        if ($derivado !== null) {
            $sql = 'SELECT nfsid, nfslwstatus, nfsidoperacao, nfslwocorridoem FROM notafiscal WHERE nfsid = '
                 . (int) $derivado . ' LIMIT 1';
            lwnfse_log('webhook: resgate pelo idOperacao', $sql);
            foreach (lwnfse_db_consultar($sql) as $candidata) {
                if (is_array($candidata) && isset($candidata['nfsid'])) {
                    $gravado = isset($candidata['nfsidoperacao']) ? $candidata['nfsidoperacao'] : null;
                    if ($gravado === null || $gravado === '') {
                        $linha = $candidata;
                        lwnfse_log('webhook: resgatada nfsid ' . $candidata['nfsid']
                            . ' pelo idOperacao ' . $idOperacao);
                    } else {
                        lwnfse_log('webhook: nfsid ' . $candidata['nfsid']
                            . ' já está em ' . $gravado . '; evento de ' . $idOperacao . ' é de tentativa anterior');
                    }
                }
            }
        }
    }

    if ($linha === null) {
        $resultado['mensagem'] = 'Nota do webhook não localizada em notafiscal ('
            . ($idOperacao !== null ? $idOperacao : '?') . ').';
        return $resultado;
    }
    $lwnfsid = (int) $linha['nfsid'];
    $resultado['nfsid'] = $lwnfsid;

    // Evento de tentativa anterior: a linha já avançou para outro idOperacao.
    $gravado = isset($linha['nfsidoperacao']) ? $linha['nfsidoperacao'] : null;
    if ($gravado !== null && $gravado !== '' && $idOperacao !== null && $gravado !== $idOperacao) {
        $resultado['ok'] = true;
        $resultado['mensagem'] = 'Evento ignorado: é de ' . $idOperacao
            . ' e a nota já está em ' . $gravado . '.';
        lwnfse_log('webhook: IGNORADO (tentativa anterior) nfsid ' . $lwnfsid, $resultado['mensagem']);
        return $resultado;
    }

    // --- Guarda 2: ordenação por ocorridoEm ---------------------------
    //
    // A fila de entrega reordena eventos sob retentativa, então um evento
    // antigo pode chegar depois de um mais novo da mesma nota. Esta guarda
    // vem ANTES do despacho por tipo de propósito: sem ela, um
    // cancelamento_rejeitado reentregue depois de a nota já ter sido
    // cancelada num segundo pedido a traria de volta para "Autorizado" —
    // erro fiscal silencioso, porque o status resultante é plausível.
    $instante = lwnfse_instante(isset($evento['ocorridoEm']) ? $evento['ocorridoEm'] : null);
    $instanteGravado = isset($linha['nfslwocorridoem']) ? $linha['nfslwocorridoem'] : null;
    if ($instante !== null && $instanteGravado !== null && $instanteGravado !== ''
        && strcmp($instante, $instanteGravado) < 0) {
        $resultado['ok'] = true;
        $resultado['mensagem'] = 'Evento ignorado: ocorrido em ' . $instante
            . ', anterior ao ' . $instanteGravado . ' já aplicado.';
        lwnfse_log('webhook: IGNORADO (ocorridoEm anterior) nfsid ' . $lwnfsid, $resultado['mensagem']);
        return $resultado;
    }

    // --- Guarda 3: posição do status, só como reserva ------------------
    //
    // Vale para nota anterior a esta versão, que não tem nfslwocorridoem
    // gravado. O cancelamento_rejeitado é a exceção: ele traz
    // nota.status = autorizada, posição menor que a do
    // cancelamento_solicitado gravado, e seria descartado — deixando a nota
    // presa em "Cancelamento solicitado" sem o motivo da recusa.
    $atual = isset($linha['nfslwstatus']) ? $linha['nfslwstatus'] : null;
    if (($instante === null || $instanteGravado === null || $instanteGravado === '')
        && $tipo !== 'cancelamento_rejeitado'
        && $atual !== null && lwnfse_rank_status($statusApi) < lwnfse_rank_status($atual)) {
        $resultado['ok'] = true;
        $resultado['mensagem'] = 'Evento ignorado: ' . $statusApi . ' é anterior ao ' . $atual . ' já gravado.';
        lwnfse_log('webhook: IGNORADO (fora de ordem) nfsid ' . $lwnfsid, $resultado['mensagem']);
        return $resultado;
    }

    // --- Despacho por TIPO do evento ----------------------------------
    //
    // Decidir por nota.status não serve mais: cancelamento_rejeitado,
    // analise_fiscal_registrada, analise_fiscal_rejeitada e
    // analise_fiscal_indeferida chegam todos com status 'autorizada' sem
    // serem autorização. Pelo status, a biblioteca regravaria "Autorizado"
    // e sobrescreveria nfsapimensagem.
    $analiseFiscal = (isset($nota['analiseFiscal']) && is_array($nota['analiseFiscal']))
        ? $nota['analiseFiscal'] : array();

    if ($tipo === 'cancelamento_rejeitado') {
        $campos = lwnfse_campos_da_nota($nota, $cfg);
        $campos['status'] = lwnfse_status_sistema('autorizada', $cfg);
        $campos['lwstatus'] = 'autorizada';
        $campos['cancelamento'] = false;   // zera nfsdtcancelamento
        $cancel = (isset($nota['cancelamento']) && is_array($nota['cancelamento']))
            ? $nota['cancelamento'] : array();
        $codigo = isset($cancel['erro']['codigo']) ? $cancel['erro']['codigo'] : 'CANCELAMENTO_REJEITADO';
        $msgErro = isset($cancel['erro']['mensagem']) ? $cancel['erro']['mensagem'] : 'Sem mensagem da Sefin.';
        $campos['codigo'] = $codigo;
        $campos['mensagem'] = 'Cancelamento rejeitado: ' . $codigo . ' - ' . $msgErro
            . '. A nota segue autorizada; um novo pedido pode ser feito.';
        if ((string) $codigo === 'E0822') {
            // Fora do prazo: o cancelamento direto não é mais aceito.
            $campos['mensagem'] .= ' Fora do prazo de cancelamento: o caminho é a '
                . 'análise fiscal para cancelamento, pedida fora da biblioteca.';
        }
        $campos['erros'] = $codigo . ': ' . $msgErro;

    } elseif ($tipo === 'analise_fiscal_registrada' || $tipo === 'analise_fiscal_rejeitada'
           || $tipo === 'analise_fiscal_indeferida') {
        // A nota continua autorizada: a análise fiscal não muda o status.
        // Grava SÓ o andamento, sem passar por lwnfse_campos_da_nota, que
        // devolveria status e sobrescreveria o que já está na linha.
        $andamento = 'Análise fiscal: '
            . (isset($analiseFiscal['status']) ? $analiseFiscal['status'] : $tipo);
        if (isset($analiseFiscal['erro']['mensagem'])) {
            $andamento .= '. ' . $analiseFiscal['erro']['mensagem'];
        }
        if (isset($analiseFiscal['resultado']['motivo'])) {
            $andamento .= '. Decisão do município: ' . $analiseFiscal['resultado']['motivo'];
        }
        if ($tipo === 'analise_fiscal_indeferida') {
            $andamento .= ' A nota não pode mais ser cancelada nem substituída pela API LideraNota.';
        }
        $campos = array('mensagem' => $andamento, 'json' => lwnfse_json($nota));

    } elseif ($tipo === 'autorizada' || $tipo === 'rejeitada'
           || $tipo === 'cancelada' || $tipo === 'substituida') {
        $campos = lwnfse_campos_da_nota($nota, $cfg);

    } else {
        // Tipo que esta versão não conhece. A API exige 2xx a qualquer tipo:
        // responder fora disso faz a API LideraNota reentregar até esgotar as
        // tentativas. Registra e não toca na nota.
        $resultado['ok'] = true;
        $resultado['mensagem'] = 'Evento de tipo não reconhecido (' . $tipo . '); nada alterado na nota.';
        lwnfse_log('webhook: TIPO DESCONHECIDO nfsid ' . $lwnfsid, $resultado['mensagem']);
        return $resultado;
    }

    // Instante do evento aplicado, para a guarda 2 das próximas entregas.
    if ($instante !== null) {
        $campos['ocorridoem'] = $instante;
    }

    // --- IBS/CBS: o que a Sefin calculou ------------------------------
    // Reaproveita a análise que lwnfse_campos_da_nota já fez, quando o ramo
    // passou por ela; o ramo da análise fiscal não passa, então calcula.
    $analiseIbs = isset($campos['ibsCbs']) ? $campos['ibsCbs'] : lwnfse_analisar_ibscbs($nota);
    $resultado['ibsCbs'] = $analiseIbs;
    $resultado['cobrancaPendente'] = $analiseIbs['cobrancaPendente'];
    $campos['mensagem'] = lwnfse_ibscbs_anexar(
        isset($campos['mensagem']) ? $campos['mensagem'] : '', $analiseIbs);

    lwnfse_gravar_resultado($lwnfsid, $campos);

    $resultado['ok'] = true;
    $resultado['mensagem'] = lwnfse_ibscbs_anexar(
        'nfsid ' . $lwnfsid . ' — ' . $tipo . ' aplicado.', $analiseIbs);

    return $resultado;
}

// =====================================================================
// 11. CANCELAMENTO
// =====================================================================

// O motivo é TEXTO de 15 a 255 caracteres. Por compatibilidade com códigos
// numéricos, '1' (erro de emissão) e '2' (serviço não concluído) são
// traduzidos para texto, para não quebrar chamadas e configurações existentes.
function lwnfse_motivo_cancelamento($motivo, $cfg = null)
{
    $motivo = trim((string) $motivo);
    if ($motivo === '') {
        $motivo = (string) lwnfse_cfg($cfg, 'LWNFSE_MOTIVO_PADRAO', '');
    }
    $legado = array(
        '1' => 'Cancelamento por erro na emissao da nota fiscal de servico.',
        '2' => 'Cancelamento porque o servico contratado nao foi concluido.',
    );
    if (isset($legado[$motivo])) {
        $motivo = $legado[$motivo];
    }
    return lwnfse_texto_latin1($motivo, 255);
}

function lwnfse_solicitar_cancelamento($cfg, $notaId, $motivo)
{
    $json = lwnfse_json(array('motivo' => $motivo));
    if ($json === false) {
        return lwnfse_falha('Falha ao gerar o JSON do cancelamento.');
    }
    return lwnfse_chamar_com_retentativa($cfg, 'POST', '/notas/' . rawurlencode($notaId) . '/cancelamento', $json, 60);
}

// Solicita cancelamento. Assinatura igual à de cancelarNotaFiscal($ids, $motivo, $cfg).
// O desfecho é assíncrono (webhook cancelada / cancelamento_rejeitado) e
// aparece na sincronização. Repetir o pedido é idempotente.
function cancelarNotaFiscalNacional($ids, $motivo = null, $cfg = null)
{
    $cfg = lwnfse_config($cfg);
    $resultado = array('ok' => false, 'mensagem' => '', 'solicitados' => 0, 'itens' => array());

    $motivo = lwnfse_motivo_cancelamento($motivo, $cfg);
    if (strlen($motivo) < 15) {
        $resultado['mensagem'] = 'Informe um motivo de cancelamento com ao menos 15 caracteres (a API LideraNota exige texto, não código).';
        return $resultado;
    }

    $notas = lwnfse_carregar_notas($ids, false);
    if (!$notas) {
        $resultado['mensagem'] = 'Nenhuma nota encontrada para os identificadores informados.';
        return $resultado;
    }
    $pausa = (int) lwnfse_cfg($cfg, 'LWNFSE_PAUSA_MICROSSEGUNDOS', 250000);

    foreach ($notas as $lwnfsid => $nota) {
        if (lwnfse_campo($nota, 'nfslwnotaid') === null) {
            $resultado['itens'][$lwnfsid] = array('ok' => false, 'mensagem' => 'Nota ainda não enviada à API LideraNota.');
            continue;
        }
        $r = lwnfse_solicitar_cancelamento($cfg, $nota['nfslwnotaid'], $motivo);
        usleep($pausa);

        if (!$r['ok']) {
            $msg = ($r['codigo'] === 'NOTA_NAO_AUTORIZADA')
                ? 'Só nota autorizada pode ser cancelada; sincronize o status antes.'
                : $r['mensagem'];
            $resultado['itens'][$lwnfsid] = array('ok' => false, 'mensagem' => $msg);
            lwnfse_gravar_resultado($lwnfsid, array('status' => 'Erro cancelamento',
                'sucesso' => false, 'codigo' => $r['codigo'], 'mensagem' => $msg));
            continue;
        }

        $cancelamento = $r['dados'];
        $status = isset($cancelamento['status']) ? $cancelamento['status'] : 'solicitado';
        $registrado = ($status === 'registrado');
        $resultado['solicitados']++;
        $resultado['itens'][$lwnfsid] = array('ok' => true, 'mensagem' => 'Cancelamento ' . $status . '; aguarde o desfecho.');
        lwnfse_gravar_resultado($lwnfsid, array(
            'status' => $registrado ? 'Cancelada' : 'Cancelamento solicitado',
            'lwstatus' => $registrado ? 'cancelada' : 'cancelamento_solicitado',
            'sucesso' => true, 'codigo' => null,
            'mensagem' => 'Cancelamento ' . $status . ': ' . $motivo,
            'json' => lwnfse_json($cancelamento),
            'cancelamento' => $registrado,
        ));
    }

    $resultado['ok'] = $resultado['solicitados'] > 0;
    $resultado['mensagem'] = $resultado['solicitados'] . ' cancelamento(s) solicitado(s).';
    return $resultado;
}


?>
