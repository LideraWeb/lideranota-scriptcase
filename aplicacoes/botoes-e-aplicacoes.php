<?php
// =====================================================================
// botoes-e-aplicacoes.php — códigos ScriptCase do kit de integração LideraNota
// Kit 1.2.0 (biblioteca lwNFSE_core.php, lwnfse_versao() = kit-1.2.0-core)
// =====================================================================
//
// ESTE ARQUIVO NÃO RODA SOZINHO. É um caderno de trechos para copiar e
// colar dentro do ScriptCase. Ele contém macros do ScriptCase ({campo},
// [gVariavel]) que não são PHP válido fora do gerador, então `php -l`
// sobre o arquivo inteiro vai acusar erro — isso é esperado.
//
// Cada bloco começa em "// ===== BLOCO n =====" e termina em
// "// ===== FIM DO BLOCO n =====". Copie o que está ENTRE as duas linhas,
// sem incluir "<?php".
//
// ---------------------------------------------------------------------
// ÍNDICE
// ---------------------------------------------------------------------
//   BLOCO 0  Pré-requisitos e DDL opcional (lwnfse_evento)
//   BLOCO 1  notafiscalForm — botão "Registrar nota na API LideraNota"
//   BLOCO 2  notafiscalForm — botão "Consultar nota"
//   BLOCO 3  notafiscalForm — botão "Cancelar nota"
//   BLOCO 4  lwnfse_danfe_pdf_blank
//   BLOCO 5  lwnfse_xml_blank
//   BLOCO 6  lwnfse_webhook_blank
//   BLOCO 7  notafiscalForm — campos da nota por coluna e intermediário
//            (só configuração do formulário; nenhum código novo)
//
// ---------------------------------------------------------------------
// O QUE VALE PARA TODOS
// ---------------------------------------------------------------------
// 1. Em cada aplicação, anexe a biblioteca lwNFSE_core.php em
//    Programação > Bibliotecas > Bibliotecas do projeto.
//
// 2. Nenhum bloco escreve o token em tela, em log ou em mensagem. Não
//    acrescente print_r($cfg) em produção: $cfg carrega o token da API e
//    o token do webhook.
//
// 3. Regenere as aplicações depois de alterar a biblioteca. O ScriptCase
//    congela um snapshot da biblioteca dentro da aplicação gerada; sem
//    regenerar, a aplicação continua rodando a cópia antiga. Para
//    conferir qual cópia está no ar, chame lwnfse_versao().
//
// 4. Depuração: lwnfse_debug(true) ANTES de chamar qualquer entrada
//    imprime o passo a passo. Deixe desligado em produção, e NUNCA ligue
//    nas blanks binárias (4 e 5) — o HTML do debug corrompe o arquivo.
//
// 5. Os três botões (blocos 1 a 3) NÃO escrevem em notafiscal nem mexem
//    nos campos do formulário. Quem grava é a biblioteca, dentro de cada
//    entrada pública, por lwnfse_gravar_resultado. O botão só lê o
//    retorno e mostra ao operador.
//
// 6. BANCO GRAVADO EM UTC. Configure na apiDetalhe (apd_apiid = 5):
//      LWNFSE_TIMEZONE = America/Sao_Paulo
//    A biblioteca para de usar NOW() do MySQL nas colunas de data do
//    sistema e grava literal calculado no PHP com fuso EXPLÍCITO — não
//    depende de date_default_timezone_set nem de SET time_zone. A blank
//    do webhook usa a mesma lwnfse_agora() no evt_recebidoem.
//    Nos clientes de banco local, deixe vazia: aí nada muda.
//    nfslwocorridoem continua em UTC de propósito (ver a biblioteca).
//
// 7. NOME DE VARIÁVEL NÃO PODE SER NOME DE CAMPO. O ScriptCase reescreve
//    qualquer variável homônima de um campo da aplicação: num botão do
//    notafiscalForm, $nfsid vira $this->nfsid — e a reescrita é parcial,
//    então sobra "Undefined variable". Por isso os blocos usam $lwnfsid.
//    Vale para qualquer variável que você acrescentar: $nfsstatus,
//    $nfsnumero, $nfschave e companhia estão todos fora.
//
// 8. REGRA DA MACRO sc_exec_sql — vale para os blocos 4, 5 e 6.
//    O ScriptCase troca a macro por um BLOCO de comandos antes de
//    compilar. Então: comando próprio (nunca em ternário, atribuição ou
//    concatenação), UM argumento, em variável simples, sem vírgula dentro
//    dos parênteses. Monte a SQL numa variável antes e passe a variável.
//    O segundo argumento (nome da conexão) não aceita variável.
//
// 9. As mensagens usam a sua exibirMsgConfirmacao($msg, $tempoMS).
//    Convenção adotada nos três botões:
//      sucesso -> 4000 ms, a tela volta sozinha para o formulário
//      falha   -> 0 ms, o operador lê o motivo e clica em OK
//    O texto passa por htmlspecialchars antes: mensagem de erro da API é
//    conteúdo externo e vai para dentro de um <h2>.
//
// =====================================================================


// =====================================================================
// ===== BLOCO 0 — PRÉ-REQUISITOS =====
// =====================================================================
//
// 0.1 Colunas da tabela notafiscal: nfslwocorridoem CHAR(26) e
//     nfsapicodigo VARCHAR(45). O DDL do kit (banco/lwnfse_core.sql) já as
//     cria; num banco existente, acrescente as duas.
//
// 0.2 Deduplicação de evento de webhook — OPCIONAL.
//
//     O guia do desenvolvedor (webhooks) pede gravar os eventoId
//     recebidos e ignorar o repetido. Hoje a biblioteca não faz isso, e mesmo assim um replay
//     é inofensivo: o guard de ocorridoEm descarta evento mais antigo,
//     e um evento repetido grava os mesmos valores. A tabela abaixo acrescenta
//     principalmente RASTRO: fica o histórico de tudo que chegou, com
//     data, tipo e resultado — útil para auditoria fiscal e para
//     investigar nota que "não atualizou".
//
//     O BLOCO 6 detecta a tabela sozinho: se ela existir, usa; se não
//     existir, segue sem deduplicar. Não precisa configurar nada.
//
//     CREATE TABLE lwnfse_evento (
//         evt_eventoid   CHAR(36)     NOT NULL PRIMARY KEY,
//         evt_notaid     CHAR(36)     NULL,
//         evt_nfsid      INT          NULL,
//         evt_tipo       VARCHAR(30)  NULL,
//         evt_ocorridoem CHAR(26)     NULL,
//         evt_recebidoem DATETIME     NOT NULL,
//         evt_resultado  VARCHAR(255) NULL,
//         KEY idx_evt_nfsid (evt_nfsid),
//         KEY idx_evt_notaid (evt_notaid)
//     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
//
// 0.3 Variáveis globais de ENTRADA a declarar em
//     Aplicação > Propriedades > Variáveis globais:
//       lwnfse_danfe_pdf_blank  →  gNFSID_LWNFSEB   (Entrada, Sessão)
//       lwnfse_xml_blank        →  gNFSID_LWNFSEB   (Entrada, Sessão)
//       lwnfse_webhook_blank    →  nenhuma
//
// ===== FIM DO BLOCO 0 =====


// =====================================================================
// ===== BLOCO 1 — notafiscalForm, botão "Registrar nota na API LideraNota" =====
// =====================================================================
//
// Tipo do botão: PHP.
// Onde: notafiscalForm > Botões > Novo > PHP.
//
// A emissão é ASSÍNCRONA. O 202 da API LideraNota confirma só a RECEPÇÃO: a nota
// sai daqui como "Processando". A autorização chega depois, por webhook
// (BLOCO 6) ou pelo botão Consultar (BLOCO 2). Por isso este botão nunca
// mostra "autorizada" logo após o clique — e isso não é erro.
//
// A GRAVAÇÃO EM notafiscal É DA BIBLIOTECA. emitirNotaFiscalNacional
// chama lwnfse_gravar_resultado para cada nota e grava idOperacao,
// loteId, notaId, status, lwstatus e mensagem. O botão não repete nada
// disso: só traduz o retorno para o operador.
//
// Convenção de tempo da exibirMsgConfirmacao:
//   sucesso -> 4000 ms, volta sozinho para o formulário
//   falha   -> 0, o operador lê o motivo e clica em OK
//
// ---------------------------------------------------------------------

$lwnfsid = (int) {nfsid};

if ($lwnfsid <= 0) {
    exibirMsgConfirmacao('Salve a nota antes de enviá-la à API LideraNota.');
} else {

    // Debug LIGADO neste projeto de referência: imprime o passo a passo
    // da emissão, que é como se descobre por que uma nota não saiu.
    // Comente esta linha ao entrar em produção.
    lwnfse_debug(true);

    $cfg = lwnfse_carregar_config();
    $r = emitirNotaFiscalNacional($lwnfsid, $cfg);

    // itens é indexado por nfsid; com uma nota só, pegamos a única entrada.
    $item = isset($r['itens'][$lwnfsid]) ? $r['itens'][$lwnfsid] : null;

    if ($item === null) {
        // Nenhum item: a nota não entrou no filtro de pendentes. Quase
        // sempre nfsstatus já é Autorizado/Cancelado.
        $msg = ($r['mensagem'] !== '') ? $r['mensagem'] : 'Nada a enviar para esta nota.';
        exibirMsgConfirmacao(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
    } elseif ($item['ok']) {
        $msg = 'Nota recebida pela API LideraNota.';
        if (!empty($item['notaid'])) {
            $msg .= ' notaId: ' . $item['notaid'] . '.';
        }
        $msg .= ' A autorização chega por webhook; use Consultar se demorar.';
        exibirMsgConfirmacao(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'), 4000);
    } else {
        // Recusa local (dados inválidos) ou recusa da API. A biblioteca já
        // gravou o motivo em notafiscal; aqui só mostramos.
        exibirMsgConfirmacao('Não enviada: '
            . htmlspecialchars($item['mensagem'], ENT_QUOTES, 'UTF-8'));
    }
}

// ===== FIM DO BLOCO 1 =====


// =====================================================================
// ===== BLOCO 2 — notafiscalForm, botão "Consultar nota" =====
// =====================================================================
//
// Tipo do botão: PHP.
//
// Consulta a API LideraNota e GRAVA o resultado em notafiscal. É o caminho
// oficial quando o webhook está fora do ar, quando a entrega esgotou as
// tentativas, e para nota em pendente_intervencao — que NÃO gera webhook
// nenhum e só se resolve consultando.
//
// Usa sincronizarNotaFiscalNacional em vez de uma consulta crua por
// notaId porque ela resolve sozinha o caminho: consulta por lote quando
// há loteId, cai para consulta individual quando o lote falha, e busca
// por idOperacao a nota cujo envio perdeu a resposta.
//
// A GRAVAÇÃO EM notafiscal É DA BIBLIOTECA: sincronizarNotaFiscalNacional
// passa o retorno da API por lwnfse_campos_da_nota e grava status,
// número, chave de acesso, data de emissão e mensagem.
//
// ---------------------------------------------------------------------

$lwnfsid = (int) {nfsid};

if ($lwnfsid <= 0) {
    exibirMsgConfirmacao('Nota não identificada.');
} else {

    $cfg = lwnfse_carregar_config();
    $r = sincronizarNotaFiscalNacional($lwnfsid, $cfg);

    $item = isset($r['itens'][$lwnfsid]) ? $r['itens'][$lwnfsid] : null;

    if ($item === null) {
        $msg = ($r['mensagem'] !== '') ? $r['mensagem'] : 'Nota não localizada.';
        exibirMsgConfirmacao(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
    } elseif ($item['ok']) {
        $msg = 'Status na API LideraNota: ' . $item['status'] . '.';
        if (!empty($item['mensagem'])) {
            $msg .= ' ' . $item['mensagem'];
        }
        exibirMsgConfirmacao(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'), 4000);
    } else {
        exibirMsgConfirmacao(htmlspecialchars($item['mensagem'], ENT_QUOTES, 'UTF-8'));
    }
}

// ===== FIM DO BLOCO 2 =====


// =====================================================================
// ===== BLOCO 3 — notafiscalForm, botão "Cancelar nota" =====
// =====================================================================
//
// Tipo do botão: PHP.
//
// CONFIGURE A CONFIRMAÇÃO no próprio botão (propriedades do botão >
// mensagem de confirmação). Cancelamento de NFS-e não se desfaz: a nota
// cancelada não volta, e emitir de novo exige nova DPS.
//
// O motivo é TEXTO LIVRE com no mínimo 15 caracteres — a API LideraNota não
// aceita código numérico. Por compatibilidade com códigos numéricos, a
// biblioteca ainda traduz '1' e '2' para texto.
//
// De onde vem o motivo: ajuste a linha marcada ORIGEM DO MOTIVO.
//   - campo do formulário:  $motivo = {nfsmotivocancelamento};
//   - texto fixo:           $motivo = 'Cancelamento por erro na emissão.';
//   - padrão da apiDetalhe: $motivo = '';   (usa LWNFSE_MOTIVO_PADRAO)
//
// O desfecho é ASSÍNCRONO. A API LideraNota responde "solicitado" e o resultado
// final (cancelada ou cancelamento_rejeitado) chega por webhook. A nota
// fica em "Cancelamento solicitado" até lá.
//
// A GRAVAÇÃO EM notafiscal É DA BIBLIOTECA: cancelarNotaFiscalNacional
// grava 'Cancelamento solicitado' / 'Cancelada' e o motivo, ou
// 'Erro cancelamento' com a recusa.
//
// Não há pré-teste de nota não enviada aqui: a própria biblioteca
// devolve "Nota ainda não enviada à API LideraNota" quando falta o notaId, e
// ela lê do banco — o campo do formulário poderia estar desatualizado.
//
// ---------------------------------------------------------------------

$lwnfsid = (int) {nfsid};

// ---- ORIGEM DO MOTIVO ----------------------------------------------
$motivo = '';
// ---------------------------------------------------------------------

if ($lwnfsid <= 0) {
    exibirMsgConfirmacao('Nota não identificada.');
} else {

    $cfg = lwnfse_carregar_config();

    // Valida o tamanho ANTES de chamar a API: assim o operador recebe o
    // aviso na hora, em vez de um erro vindo de fora.
    $resolvido = lwnfse_motivo_cancelamento($motivo, $cfg);
    if (strlen($resolvido) < 15) {
        exibirMsgConfirmacao('Informe um motivo de cancelamento com ao menos 15 caracteres.');
    } else {

        $r = cancelarNotaFiscalNacional($lwnfsid, $motivo, $cfg);
        $item = isset($r['itens'][$lwnfsid]) ? $r['itens'][$lwnfsid] : null;

        if ($item === null) {
            $msg = ($r['mensagem'] !== '') ? $r['mensagem'] : 'Nota não localizada.';
            exibirMsgConfirmacao(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
        } elseif ($item['ok']) {
            exibirMsgConfirmacao(htmlspecialchars($item['mensagem'], ENT_QUOTES, 'UTF-8')
                . ' O desfecho chega por webhook.', 4000);
        } else {
            // 'Só nota autorizada pode ser cancelada' é o caso comum:
            // a nota foi autorizada na Sefin mas o status local está velho.
            exibirMsgConfirmacao(htmlspecialchars($item['mensagem'], ENT_QUOTES, 'UTF-8'));
        }
    }
}

// ===== FIM DO BLOCO 3 =====


// =====================================================================
// ===== BLOCO 4 — lwnfse_danfe_pdf_blank =====
// =====================================================================
//
// Blank. Renderiza o DANFSe (Documento Auxiliar da NFS-e) no navegador.
// Entrada: [gNFSID_LWNFSEB] (global de Entrada).
//
// Chame de um botão/link do formulário ou da grid:
//   sc_redir(lwnfse_danfe_pdf_blank, gNFSID_LWNFSEB = {nfsid}, '_blank');
//
// Em Aplicação > Propriedades, desligue cabeçalho e rodapé: qualquer
// HTML do template vira lixo no começo do PDF.
//
// DUAS SAÍDAS, escolhidas pelo parâmetro raw da URL:
//
//   sem raw   página com uma barra ("Baixar") e o PDF num iframe
//   raw=1     os bytes do PDF, com o nome no Content-Disposition
//
// POR QUE A PÁGINA EXISTE. O visualizador de PDF do Chrome tem botão de
// download próprio, e esse botão NÃO usa o Content-Disposition: ele sugere
// "download.pdf". O header está correto — medi: num download comum o
// Chrome usa o nome dele, e o header inclusive tem precedência sobre o
// atributo download de um link. O que não dá para controlar é o botão
// interno do visualizador. Então a barra põe um botão que passa pelo
// caminho normal de download, onde o nome vale.
//
// Quem preferir sem a barra: chame a blank já com raw=1 na URL, ou troque
// 'inline' por 'attachment' mais abaixo — aí o arquivo baixa direto, com o
// nome certo, sem passar pelo visualizador.
//
// ---------------------------------------------------------------------

// Erro impresso no meio de um PDF corrompe o arquivo e o navegador mostra
// "falha ao carregar". Em binário, erro vai para o log, nunca para a saída.
ini_set('display_errors', '0');

$lwnfsid = (int) [gNFSID_LWNFSEB];

// Resposta de erro em HTML. Usada antes de qualquer byte binário sair.
if (!function_exists('lwb_erro_http')) {
    function lwb_erro_http($codigo, $texto)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code($codigo);
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!doctype html><meta charset="utf-8">'
           . '<div style="font:14px/1.5 sans-serif;padding:24px">'
           . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</div>';
        exit;
    }
}

if ($lwnfsid <= 0) {
    lwb_erro_http(400, 'Nota fiscal não informada.');
}

// Lê da notafiscal_vw, não da notafiscal: o nome do arquivo precisa de
// pesnome, e a data de emissão sai de autorizadaEm, dentro de nfsapijson.
$linha = lw_lookup("SELECT nfsid, nfslwnotaid, nfsnumero, nfsstatus, nfslwstatus,
                           nfspdf, nfsapijson, nfsdatahoraevento, pesnome
                      FROM notafiscal_vw WHERE nfsid = $lwnfsid");
if (!$linha || !isset($linha[0])) {
    lwb_erro_http(404, 'Nota fiscal não encontrada.');
}
$nota = $linha[0];

// --- 1. Usa o PDF já gravado, quando houver. -------------------------
$pdf = null;
if (!empty($nota['nfspdf'])) {
    $decodificado = base64_decode($nota['nfspdf'], true);
    $pdf = ($decodificado === false) ? $nota['nfspdf'] : $decodificado;
}

// --- 2. Senão, baixa da API LideraNota e guarda para a próxima abertura. -----
if ($pdf === null) {
    if (empty($nota['nfslwnotaid'])) {
        lwb_erro_http(409, 'Nota ainda não enviada à API LideraNota; não há DANFSe.');
    }
    $cfg = lwnfse_carregar_config();
    $r = lwnfse_baixar_danfse($cfg, $nota['nfslwnotaid']);

    if (!$r['ok']) {
        if ($r['codigo'] === 'NOTA_NAO_AUTORIZADA') {
            lwb_erro_http(409, 'A nota não está autorizada; o DANFSe só existe após a autorização.');
        }
        if ($r['codigo'] === 'DANFSE_INDISPONIVEL_TEMPORARIAMENTE') {
            lwb_erro_http(503, 'DANFSe indisponível no momento. Tente novamente em '
                . $r['retryafter'] . ' segundos.');
        }
        lwb_erro_http(502, 'Falha ao obter o DANFSe: ' . $r['mensagem']);
    }
    $pdf = $r['corpo'];

    // Cache: evita uma chamada à API a cada abertura.
    //
    // A SQL é montada FORA da macro. sc_exec_sql é macro: o ScriptCase a
    // substitui por um bloco de comandos antes de compilar, e concatenação
    // dentro dos parênteses faz o bloco sair quebrado. Argumento sempre em
    // variável simples.
    $sqlCache = "UPDATE notafiscal SET nfspdf = '" . base64_encode($pdf) . "' WHERE nfsid = " . $lwnfsid;
    sc_exec_sql($sqlCache);
}

if ($pdf === null || $pdf === '') {
    lwb_erro_http(502, 'DANFSe veio vazio.');
}

// --- 3. Entrega o PDF. -----------------------------------------------
// Nome sugerido ao salvar:
//   NFS <AAAA><numero com 6 digitos> - <DDMMAAAA> - <NOME DO CLIENTE>.pdf
//   NFS 2026000305 - 29102026 - CLIENTE EXEMPLO LTDA.pdf
//
// MONTADO AQUI DE PROPOSITO, sem chamar funcao da lwNFSE_core.php. A blank e
// colada em projetos cuja copia da biblioteca pode ser mais antiga, e o
// ScriptCase congela um snapshot dela em cada aplicacao gerada: chamar uma
// funcao que aquele snapshot nao tem derruba tudo com 500 e nenhuma
// mensagem, porque display_errors esta desligado aqui.

// Data de emissao. A NFS-e nao tem coluna para ela: o instante da
// autorizacao vem da API em autorizadaEm e fica dentro do nfsapijson, em
// UTC. Precisa virar hora local, senao toda nota autorizada depois das 21h
// sai com a data do dia seguinte.
$dataEmissao = '';
if (!empty($nota['nfsapijson'])) {
    $apiNota = json_decode($nota['nfsapijson'], true);
    if (is_array($apiNota) && !empty($apiNota['autorizadaEm'])) {
        try {
            $d = new DateTime($apiNota['autorizadaEm']);
            $d->setTimezone(new DateTimeZone('America/Sao_Paulo'));
            $dataEmissao = $d->format('Y-m-d');
        } catch (Exception $e) {
            $dataEmissao = '';
        }
    }
}
if ($dataEmissao === '' && !empty($nota['nfsdatahoraevento'])) {
    // Reserva: ultimo evento aplicado, ja no fuso do banco.
    $dataEmissao = substr((string) $nota['nfsdatahoraevento'], 0, 10);
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataEmissao)) {
    $dataEmissao = date('Y-m-d');
}

// Ano e data saem da MESMA fonte, entao nunca se contradizem.
$ano = substr($dataEmissao, 0, 4);
$ddmmaaaa = substr($dataEmissao, 8, 2) . substr($dataEmissao, 5, 2) . $ano;

// Sem numero (nota ainda nao autorizada) usa o nfsid marcado com SN, para
// o arquivo nao sair 000000 e se confundir com outro.
$numero = lwnfse_preg('/\D/', '', (string) (isset($nota['nfsnumero']) ? $nota['nfsnumero'] : ''));
$serial = ($numero !== '')
    ? str_pad($numero, 6, '0', STR_PAD_LEFT)
    : 'SN' . str_pad((string) $lwnfsid, 6, '0', STR_PAD_LEFT);

// Tira o que Windows, macOS e Linux recusam em nome de arquivo.
$cliente = isset($nota['pesnome']) ? (string) $nota['pesnome'] : '';
$cliente = lwnfse_preg('#[/\\\\:*?"<>|]#', ' ', $cliente);
$cliente = lwnfse_preg('/[\x00-\x1F\x7F]/', '', $cliente);
$cliente = trim(lwnfse_preg('/\s+/', ' ', $cliente));
// Corte ciente de UTF-8: substr cru partiria um acento ao meio.
$curto = lwnfse_preg('/^(.{0,60}).*$/us', '$1', $cliente);
if ($curto !== null && $curto !== '') {
    $cliente = trim($curto);
}

$nomeArquivo = 'NFS ' . $ano . $serial . ' - ' . $ddmmaaaa;
if ($cliente !== '') {
    $nomeArquivo .= ' - ' . $cliente;
}
$nomeArquivo .= '.pdf';

// Content-Disposition com as duas formas do nome: navegador antigo le o
// filename simples, o atual prefere o filename* em UTF-8 com acento.
$nomeAscii = str_replace(
    array('á','à','ã','â','ä','é','è','ê','í','ì','î','ó','ò','ô','õ','ö','ú','ù','û','ü','ç','ñ',
          'Á','À','Ã','Â','Ä','É','È','Ê','Í','Ì','Î','Ó','Ò','Ô','Õ','Ö','Ú','Ù','Û','Ü','Ç','Ñ'),
    array('a','a','a','a','a','e','e','e','i','i','i','o','o','o','o','o','u','u','u','u','c','n',
          'A','A','A','A','A','E','E','E','I','I','I','O','O','O','O','O','U','U','U','U','C','N'),
    $nomeArquivo);
$nomeAscii = lwnfse_preg('/[^\x20-\x7E]/', '', $nomeAscii);
$nomeAscii = str_replace('"', '', $nomeAscii);
if ($nomeAscii === '') {
    $nomeAscii = 'NFSe.pdf';
}
$disposicaoArquivo = '; filename="' . $nomeAscii . '"; '
    . "filename*=UTF-8''" . rawurlencode($nomeArquivo);

// ---------------------------------------------------------------------
// Sem raw=1: entrega a página com a barra e o visualizador.
// ---------------------------------------------------------------------
if (empty($_GET['raw'])) {
    $urlAtual = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $urlRaw = $urlAtual . ((strpos($urlAtual, '?') === false) ? '?' : '&') . 'raw=1';
    $urlRawHtml = htmlspecialchars($urlRaw, ENT_QUOTES, 'UTF-8');
    $urlBaixar = htmlspecialchars($urlRaw . '&baixar=1', ENT_QUOTES, 'UTF-8');
    $rotulo = htmlspecialchars($nomeArquivo, ENT_QUOTES, 'UTF-8');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, max-age=0, no-store');
    }
    // O botão é um link para a MESMA blank com baixar=1, que entrega o
    // mesmo PDF com Content-Disposition: attachment.
    //
    // Por que não um link para a versão inline, nem JavaScript: medi que o
    // botão interno do visualizador do Chrome ignora o Content-Disposition
    // e sugere "download.pdf". Com attachment o arquivo não passa pelo
    // visualizador — vai direto para o download, onde o nome vale.
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
       , '<meta name="viewport" content="width=device-width,initial-scale=1">'
       , '<title>', $rotulo, '</title><style>'
       , 'html,body{margin:0;height:100%;font:14px/1.4 system-ui,sans-serif}'
       , 'body{display:flex;flex-direction:column;background:#525659}'
       , '.barra{display:flex;gap:12px;align-items:center;padding:8px 12px;'
       , 'background:#323639;color:#fff}'
       , '.nome{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
       , '.barra a{background:#1a73e8;color:#fff;text-decoration:none;'
       , 'padding:7px 16px;border-radius:4px;white-space:nowrap}'
       , '.barra a:hover{background:#1765cc}'
       , 'iframe{flex:1;border:0;width:100%}'
       , '</style></head><body>'
       , '<div class="barra"><span class="nome">', $rotulo, '</span>'
       , '<a href="', $urlBaixar, '">Baixar</a></div>'
       , '<iframe src="', $urlRawHtml, '" title="', $rotulo, '"></iframe>'
       , '</body></html>';
    exit;
}

// ---------------------------------------------------------------------
// Com raw=1: os bytes do PDF.
// ---------------------------------------------------------------------
// Esvazia o buffer do ScriptCase: qualquer HTML do template, ou a quebra
// de linha depois da tag de fechamento da biblioteca, viraria lixo no
// início do PDF.
//
// (A tag não é escrita aqui de propósito: num comentário de uma linha ela
//  ENCERRA o modo PHP, e todo o resto do arquivo sai como texto.)
while (ob_get_level() > 0) {
    ob_end_clean();
}
if (headers_sent()) {
    // Algo já imprimiu; servir binário aqui só geraria arquivo corrompido.
    exit;
}

header('Content-Type: application/pdf');
// baixar=1 -> attachment: não passa pelo visualizador, o nome vale sempre.
// sem baixar -> inline: abre no visualizador, dentro do iframe da barra.
$disposicao = empty($_GET['baixar']) ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disposicao . $disposicaoArquivo);
header('Content-Length: ' . strlen($pdf));
// Impede o navegador de adivinhar outro tipo a partir do conteúdo.
header('X-Content-Type-Options: nosniff');
// Documento fiscal não deve ficar em cache de proxy compartilhado.
header('Cache-Control: private, max-age=0, no-store');
header('Pragma: no-cache');

echo $pdf;
exit;

// ===== FIM DO BLOCO 4 =====


// =====================================================================
// ===== BLOCO 5 — lwnfse_xml_blank =====
// =====================================================================
//
// Blank. Entrega o XML autorizado como DOWNLOAD.
// Entrada: [gNFSID_LWNFSEB] (global de Entrada).
//
//   sc_redir(lwnfse_xml_blank, gNFSID_LWNFSEB = {nfsid}, '_blank');
//
// Os bytes vão exatamente como a Sefin autorizou. Não reindente, não
// reencode e não reserialize o XML: qualquer um dos três invalida a
// assinatura digital e o arquivo deixa de servir como prova fiscal.
//
// ---------------------------------------------------------------------

ini_set('display_errors', '0');

$lwnfsid = (int) [gNFSID_LWNFSEB];

if (!function_exists('lwb_erro_http')) {
    function lwb_erro_http($codigo, $texto)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code($codigo);
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!doctype html><meta charset="utf-8">'
           . '<div style="font:14px/1.5 sans-serif;padding:24px">'
           . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</div>';
        exit;
    }
}

if ($lwnfsid <= 0) {
    lwb_erro_http(400, 'Nota fiscal não informada.');
}

// Ver a observação do BLOCO 4 sobre ler da view.
$linha = lw_lookup("SELECT nfsid, nfslwnotaid, nfsnumero, nfsstatus, nfslwstatus,
                           nfsxml, nfsapijson, nfsdatahoraevento, pesnome
                      FROM notafiscal_vw WHERE nfsid = $lwnfsid");
if (!$linha || !isset($linha[0])) {
    lwb_erro_http(404, 'Nota fiscal não encontrada.');
}
$nota = $linha[0];

// --- 1. Usa o XML já gravado, quando houver. -------------------------
$xml = !empty($nota['nfsxml']) ? $nota['nfsxml'] : null;

// --- 2. Senão, baixa da API LideraNota e guarda. -----------------------------
if ($xml === null) {
    if (empty($nota['nfslwnotaid'])) {
        lwb_erro_http(409, 'Nota ainda não enviada à API LideraNota; não há XML.');
    }
    $cfg = lwnfse_carregar_config();
    $r = lwnfse_baixar_xml($cfg, $nota['nfslwnotaid']);

    if (!$r['ok']) {
        if ($r['codigo'] === 'NOTA_NAO_AUTORIZADA') {
            lwb_erro_http(409, 'A nota não está autorizada; o XML só existe após a autorização.');
        }
        lwb_erro_http(502, 'Falha ao obter o XML: ' . $r['mensagem']);
    }
    $xml = $r['corpo'];

    // SQL montada fora da macro — ver a observação do BLOCO 4.
    $sqlCache = "UPDATE notafiscal SET nfsxml = '" . addslashes($xml) . "' WHERE nfsid = " . $lwnfsid;
    sc_exec_sql($sqlCache);
}

if ($xml === null || $xml === '') {
    lwb_erro_http(502, 'XML veio vazio.');
}

// --- 3. Entrega como download. ---------------------------------------
// Nome sugerido ao salvar:
//   NFS <AAAA><numero com 6 digitos> - <DDMMAAAA> - <NOME DO CLIENTE>.xml
//   NFS 2026000305 - 29102026 - CLIENTE EXEMPLO LTDA.xml
//
// MONTADO AQUI DE PROPOSITO, sem chamar funcao da lwNFSE_core.php. A blank e
// colada em projetos cuja copia da biblioteca pode ser mais antiga, e o
// ScriptCase congela um snapshot dela em cada aplicacao gerada: chamar uma
// funcao que aquele snapshot nao tem derruba tudo com 500 e nenhuma
// mensagem, porque display_errors esta desligado aqui.

// Data de emissao. A NFS-e nao tem coluna para ela: o instante da
// autorizacao vem da API em autorizadaEm e fica dentro do nfsapijson, em
// UTC. Precisa virar hora local, senao toda nota autorizada depois das 21h
// sai com a data do dia seguinte.
$dataEmissao = '';
if (!empty($nota['nfsapijson'])) {
    $apiNota = json_decode($nota['nfsapijson'], true);
    if (is_array($apiNota) && !empty($apiNota['autorizadaEm'])) {
        try {
            $d = new DateTime($apiNota['autorizadaEm']);
            $d->setTimezone(new DateTimeZone('America/Sao_Paulo'));
            $dataEmissao = $d->format('Y-m-d');
        } catch (Exception $e) {
            $dataEmissao = '';
        }
    }
}
if ($dataEmissao === '' && !empty($nota['nfsdatahoraevento'])) {
    // Reserva: ultimo evento aplicado, ja no fuso do banco.
    $dataEmissao = substr((string) $nota['nfsdatahoraevento'], 0, 10);
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataEmissao)) {
    $dataEmissao = date('Y-m-d');
}

// Ano e data saem da MESMA fonte, entao nunca se contradizem.
$ano = substr($dataEmissao, 0, 4);
$ddmmaaaa = substr($dataEmissao, 8, 2) . substr($dataEmissao, 5, 2) . $ano;

// Sem numero (nota ainda nao autorizada) usa o nfsid marcado com SN, para
// o arquivo nao sair 000000 e se confundir com outro.
$numero = lwnfse_preg('/\D/', '', (string) (isset($nota['nfsnumero']) ? $nota['nfsnumero'] : ''));
$serial = ($numero !== '')
    ? str_pad($numero, 6, '0', STR_PAD_LEFT)
    : 'SN' . str_pad((string) $lwnfsid, 6, '0', STR_PAD_LEFT);

// Tira o que Windows, macOS e Linux recusam em nome de arquivo.
$cliente = isset($nota['pesnome']) ? (string) $nota['pesnome'] : '';
$cliente = lwnfse_preg('#[/\\\\:*?"<>|]#', ' ', $cliente);
$cliente = lwnfse_preg('/[\x00-\x1F\x7F]/', '', $cliente);
$cliente = trim(lwnfse_preg('/\s+/', ' ', $cliente));
// Corte ciente de UTF-8: substr cru partiria um acento ao meio.
$curto = lwnfse_preg('/^(.{0,60}).*$/us', '$1', $cliente);
if ($curto !== null && $curto !== '') {
    $cliente = trim($curto);
}

$nomeArquivo = 'NFS ' . $ano . $serial . ' - ' . $ddmmaaaa;
if ($cliente !== '') {
    $nomeArquivo .= ' - ' . $cliente;
}
$nomeArquivo .= '.xml';

// Content-Disposition com as duas formas do nome: navegador antigo le o
// filename simples, o atual prefere o filename* em UTF-8 com acento.
$nomeAscii = str_replace(
    array('á','à','ã','â','ä','é','è','ê','í','ì','î','ó','ò','ô','õ','ö','ú','ù','û','ü','ç','ñ',
          'Á','À','Ã','Â','Ä','É','È','Ê','Í','Ì','Î','Ó','Ò','Ô','Õ','Ö','Ú','Ù','Û','Ü','Ç','Ñ'),
    array('a','a','a','a','a','e','e','e','i','i','i','o','o','o','o','o','u','u','u','u','c','n',
          'A','A','A','A','A','E','E','E','I','I','I','O','O','O','O','O','U','U','U','U','C','N'),
    $nomeArquivo);
$nomeAscii = lwnfse_preg('/[^\x20-\x7E]/', '', $nomeAscii);
$nomeAscii = str_replace('"', '', $nomeAscii);
if ($nomeAscii === '') {
    $nomeAscii = 'NFSe.xml';
}
$disposicaoArquivo = '; filename="' . $nomeAscii . '"; '
    . "filename*=UTF-8''" . rawurlencode($nomeArquivo);

while (ob_get_level() > 0) {
    ob_end_clean();
}
if (headers_sent()) {
    exit;
}

// application/octet-stream em vez de application/xml: com o tipo genérico
// nenhum navegador tenta abrir o conteúdo num visualizador próprio.
header('Content-Type: application/octet-stream');
// 'attachment' força o download. O filename* em UTF-8 vem junto porque
// alguns navegadores antigos só entendem o filename simples.
// 'attachment' força o download.
header('Content-Disposition: attachment' . $disposicaoArquivo);
header('Content-Length: ' . strlen($xml));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, no-store');
header('Pragma: no-cache');

echo $xml;
exit;

// ===== FIM DO BLOCO 5 =====


// =====================================================================
// ===== BLOCO 6 — lwnfse_webhook_blank =====
// =====================================================================
//
// Blank. Endpoint que recebe os eventos da API LideraNota.
//
// CONFIGURAÇÃO OBRIGATÓRIA na aplicação:
//   Aplicação > Propriedades > Segurança  →  "Usa segurança": NÃO.
//   O endpoint é chamado por servidor, não por navegador logado. Com a
//   segurança ligada o ScriptCase devolve a tela de login, que é 200 —
//   e 200 encerra a entrega: o evento se PERDE em silêncio.
//
//   Aplicação > Propriedades  →  cabeçalho e rodapé desligados.
//
// URL deste webhook (a informada à LideraNota): HTTPS, com certificado de
// autoridade pública, sem usuário:senha embutidos e FINAL — sem redirect
// de http para https, de barra final ou de domínio. Redirect (3xx) nunca
// é seguido (o token não sai para outro destino) e conta como falha.
//
// CONTRATO DE RESPOSTA (guia do desenvolvedor, webhooks):
//   2xx  = entregue, não repete. Só depois de gravar.
//   401  = token ausente ou diferente. A API LideraNota repete.
//   5xx  = falha nossa. A API LideraNota repete: 1, 2, 4, 8, 16, 32 min, depois
//          de hora em hora, até o limite de tentativas da API (24 por padrão).
//   Timeout de 10 s também conta como falha. Por isso aqui não se baixa
//   XML nem DANFSe: isso fica para as blanks 4 e 5, sob demanda.
//
// ---------------------------------------------------------------------

ini_set('display_errors', '0');

// Resposta nua: nada de HTML do template. O corpo é descartado sem
// leitura pela API LideraNota — o que importa é o código.
if (!function_exists('lwb_responder')) {
    function lwb_responder($codigo, $texto = '')
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code($codigo);
            header('Content-Type: text/plain; charset=UTF-8');
        }
        echo $texto;
        exit;
    }
}

// --- 1. Token do cabeçalho X-Lwnfse-Token. ---------------------------
// Alguns servidores em CGI/FastCGI não propagam o cabeçalho para
// $_SERVER; por isso a varredura de getallheaders() como alternativa.
$token = null;
if (isset($_SERVER['HTTP_X_LWNFSE_TOKEN'])) {
    $token = $_SERVER['HTTP_X_LWNFSE_TOKEN'];
} elseif (function_exists('getallheaders')) {
    foreach (getallheaders() as $nome => $valor) {
        if (strcasecmp($nome, 'X-Lwnfse-Token') === 0) {
            $token = $valor;
            break;
        }
    }
}

// Token ausente → 401 sem processar. Nunca 2xx: 2xx encerraria a entrega
// e o evento se perderia. O valor recebido NUNCA é logado nem ecoado.
if ($token === null || $token === '') {
    lwb_responder(401, 'token ausente');
}

// --- 2. Configuração. ------------------------------------------------
// Sem configuração não dá para conferir o token. 500 (e não 401) porque
// o defeito é nosso: a API LideraNota repete e o evento sobrevive ao conserto.
$cfg = lwnfse_carregar_config();
if (!is_array($cfg) || empty($cfg['LWNFSE_TOKEN_WEBHOOK'])) {
    error_log('LideraNota webhook: LWNFSE_TOKEN_WEBHOOK ausente em apiDetalhe');
    lwb_responder(500, 'configuracao indisponivel');
}

// --- 3. Corpo. -------------------------------------------------------
$bruto = file_get_contents('php://input');
if ($bruto === false || trim($bruto) === '') {
    lwb_responder(400, 'corpo vazio');
}
$evento = json_decode($bruto, true);
if (!is_array($evento)) {
    lwb_responder(400, 'json invalido');
}

$eventoId = isset($evento['eventoId']) ? (string) $evento['eventoId'] : '';

// --- 4. Deduplicação por eventoId, quando a tabela existir. ----------
// O mesmo evento pode chegar mais de uma vez: a API LideraNota repete após
// timeout ou falha de rede, inclusive quando respondemos 2xx e a
// resposta se perdeu no caminho de volta (guia do desenvolvedor, webhooks).
$temTabela = lw_lookup("SELECT COUNT(*) AS n FROM information_schema.tables
                         WHERE table_schema = DATABASE()
                           AND table_name = 'lwnfse_evento'");
$temTabela = ($temTabela && isset($temTabela[0]['n']) && (int) $temTabela[0]['n'] > 0);

if ($temTabela && $eventoId !== '') {
    $jaVisto = lw_lookup("SELECT evt_eventoid FROM lwnfse_evento
                           WHERE evt_eventoid = '" . addslashes($eventoId) . "' LIMIT 1");
    if ($jaVisto && isset($jaVisto[0])) {
        // Repetido: ignora SEM erro e responde 2xx, senão a API LideraNota
        // continuaria repetindo até esgotar as tentativas.
        lwb_responder(200, 'duplicado');
    }
}

// --- 5. Aplica. ------------------------------------------------------
// O token vai como terceiro argumento: a comparação acontece dentro da
// biblioteca, com hash_equals (tempo constante), e o valor não circula
// por aqui.
$r = aplicarWebhookNotaFiscalNacional($evento, $cfg, $token);

// Token conferido e recusado pela biblioteca → 401, igual ao item 1.
if (!$r['ok'] && $r['mensagem'] === 'Token de webhook inválido.') {
    lwb_responder(401, 'token invalido');
}

// --- 6. Nota não localizada -> 500, ANTES de gravar o eventoId. ------
// Pode ser corrida: o webhook chegou antes de o nosso UPDATE gravar o
// notaId. 500 faz a API LideraNota repetir em 1 minuto e na segunda tentativa a
// linha já existe.
//
// A ORDEM AQUI IMPORTA. Se o eventoId fosse gravado antes deste 500, a
// retentativa — que é justamente a que resolveria a corrida — chegaria
// como duplicada, levaria 200 no item 4 e o evento se perderia de vez.
// Só se grava o eventoId do evento que termina em 2xx.
if (!$r['ok'] && strpos($r['mensagem'], 'não localizada') !== false) {
    error_log('LideraNota webhook: ' . $r['mensagem']);
    lwb_responder(500, 'nota ainda nao localizada');
}

// --- 7. Rastro. ------------------------------------------------------
if ($temTabela && $eventoId !== '') {
    $notaId = isset($evento['nota']['id']) ? (string) $evento['nota']['id'] : '';
    // lwnfse_instante devolve null quando o ocorridoEm não é uma data
    // reconhecível; sem este teste iria '' para uma coluna de instante.
    $ocorrido = isset($evento['ocorridoEm']) ? lwnfse_instante($evento['ocorridoEm']) : null;
    // Campos resolvidos um a um, depois a SQL numa variável, depois a
    // macro com essa variável. Ver a observação do BLOCO 4.
    $evNota  = ($notaId !== '') ? "'" . addslashes($notaId) . "'" : 'NULL';
    $evNfsid = ($r['nfsid'] !== null) ? (int) $r['nfsid'] : 'NULL';
    $evTipo  = ($r['tipo'] !== null) ? "'" . addslashes($r['tipo']) . "'" : 'NULL';
    $evQuando = ($ocorrido !== null) ? "'" . addslashes($ocorrido) . "'" : 'NULL';
    $evAgora = lwnfse_agora();
    $evMsg   = addslashes(substr((string) $r['mensagem'], 0, 255));

    $sqlEvento = "INSERT INTO lwnfse_evento"
        . " (evt_eventoid, evt_notaid, evt_nfsid, evt_tipo, evt_ocorridoem,"
        . "  evt_recebidoem, evt_resultado)"
        . " VALUES ('" . addslashes($eventoId) . "', " . $evNota . ", " . $evNfsid . ", "
        . $evTipo . ", " . $evQuando . ", " . $evAgora . ", '" . $evMsg . "')";
    sc_exec_sql($sqlEvento);
}

// --- 8. Resposta. ----------------------------------------------------
// 2xx também quando !ok, desde que repetir não resolva: corpo sem "nota",
// nota de outro prestador, evento de tentativa anterior. Devolver 5xx
// nesses casos faria a API LideraNota repetir 24 vezes o mesmo evento inútil.
if (!$r['ok']) {
    error_log('LideraNota webhook ignorado: ' . $r['mensagem']);
}

lwb_responder(200, 'ok');

// ===== FIM DO BLOCO 6 =====


// =====================================================================
// ===== BLOCO 7 — notafiscalForm, campos da nota por coluna =====
// =====================================================================
//
// Este bloco NÃO tem código para colar: os campos novos se configuram na
// interface do ScriptCase, no próprio notafiscalForm (Campos > Novo
// campo, ou sincronizando a tabela). Os botões dos blocos 1 a 3 não
// mudam: a biblioteca lê as colunas pela notafiscal_vw.
//
// 7.1 O formulário é da TABELA notafiscal, não da view. A notafiscal_vw
//     tem LEFT JOIN com pessoa para o intermediário e não é gravável.
//
// 7.2 Campos novos, todos OPCIONAIS. Vazio = a nota sai como sempre
//     saiu. Preenchido = o campo vai só nesta nota e prevalece sobre a
//     apiDetalhe. Formato, valor que desliga e perfil do prestador de
//     cada um: docs/estrutura-das-aplicacoes.md, seção 8.
//
//     Emitente        nfsregaptribsn (0 a 3), nfsenviarim (sim/nao),
//                     nfsemitim (texto)
//     Total dos       nfstottribformato (pTotTribSN, pTotTrib, vTotTrib
//     tributos        ou nenhum), nfsptottribsn, nfsptottribfed,
//                     nfsptottribest, nfsptottribmun, nfsvtottribfed,
//                     nfsvtottribest, nfsvtottribmun
//     ISSQN           nfstribissqn, nfstpimunidade, nfstpsusp,
//                     nfsnprocesso, nfstpretissqn
//     PIS/COFINS e    nfspiscofinscst, nfsvbcpiscofins, nfspaliqpis,
//     retenções       nfspaliqcofins, nfsvpis, nfsvcofins,
//     federais        nfstpretpiscofins, nfsvretcp, nfsvretirrf,
//                     nfsvretcsll
//     IBS/CBS         nfsibscbsenviar (sim/nao), nfsibscbscindop,
//                     nfsibscbscst, nfsibscbscclasstrib
//     Intermediário   nfs_itmpesid
//
//     Sugestão de tipo no ScriptCase: os sim/nao e os formatos do
//     totTrib como Seleção com uma opção em branco; códigos (CST,
//     cClassTrib, nProcesso) como Texto, sem máscara que tire zero à
//     esquerda; valores e percentuais como Decimal com ponto e 2 casas.
//
// 7.3 CAMPO VAZIO TEM DE GRAVAR NULL. Se o formulário gravar 0 ou 0.00
//     num campo numérico deixado em branco, a nota muda: nfsregaptribsn
//     = 0 desliga o regApTribSN da apiDetalhe e nfstpretpiscofins = 0
//     declara "retido 0" ao fisco. Depois de configurar o formulário,
//     salve uma nota com todos os campos novos em branco e confira no
//     banco que eles ficaram NULL (docs/migracao.md, seção 8).
//
// 7.4 Intermediário: campo nfs_itmpesid com lookup de pessoa. Diferente
//     do lookup do tomador (nfs_pesid), só este filtra pesativo. SQL do
//     lookup:
//
//         SELECT pesid, pesnome FROM pessoa WHERE pesativo = 1 ORDER BY pesnome
//
//     Opcional, com opção em branco: sem intermediário, nada muda.
//
// 7.5 Nenhum evento novo é necessário. Se você acrescentar um (por
//     exemplo, onValidate), nenhuma variável pode ter nome de campo:
//     $nfsvretcp, $itmnome e afins estão proibidas (RESTRICOES-SCRIPTCASE.md,
//     item 2). Use $lw... ou um nome descritivo.
//
// ===== FIM DO BLOCO 7 =====

?>
