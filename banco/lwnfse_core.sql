-- =====================================================================
-- lwnfse_core — projeto de referência para emissão de NFS-e Nacional
-- Kit de integração LideraNota 1.2.0 (biblioteca lwNFSE_core.php,
-- lwnfse_versao() = kit-1.2.0-core; edição sem envio de e-mail)
--
-- Estrutura MÍNIMA e funcional: só o necessário para emitir, acompanhar,
-- cancelar e entregar NFS-e. Serve de base para adaptação.
--
-- MySQL 5.7+ / MariaDB 10.3+. InnoDB, utf8mb4.
-- =====================================================================
--
-- COMO A BIBLIOTECA ENXERGA ESTE BANCO
--
-- Ela não conhece as tabelas: conhece DUAS coisas.
--
--   notafiscal_vw   view de LEITURA, com as colunas do contrato abaixo
--   notafiscal      objeto de ESCRITA, onde ela grava o resultado
--
-- Aqui `notafiscal` é tabela e `notafiscal_vw` é view sobre ela. Num
-- sistema que já existe, mantenha os nomes das suas tabelas e crie as
-- duas como views: assim um sistema existente entra sem tocar no
-- próprio schema.
--
-- CONTRATO DE LEITURA (o que notafiscal_vw tem de expor)
--
--   nota      nfsid, nfscompetencia, nfsvalortotal, nfsdescricao,
--             nfscodmunicipio, nfsaliquota, nfsinformacoes,
--             nfsiss_retido, nfsstatus, nfslwstatus, nfslwnotaid,
--             nfslwloteid, nfsidoperacao, nfsnumero, nfsdatahoraevento,
--             nfsapijson, nfspdf, nfsxml
--   tomador   pesid, pesnome, pescpfcnpj, pesemail, pestelefone,
--             pespais, peslogradouro, pesnumero, pescomplemento,
--             pesbairro, pescep, pescodigomunicipio
--   serviço   ctncodigo, ctmcodigo, nbscodigo
--
--   OPCIONAIS — campos da nota por coluna. Nenhuma é exigida: coluna
--   ausente na view, NULL ou vazia mantém o envio de sempre; preenchida,
--   leva o campo do contrato só naquela nota (ver
--   docs/estrutura-das-aplicacoes.md, seção 8, e a conferência 10.5).
--   nota      nfsregaptribsn, nfsenviarim, nfsemitim, nfsibscbsenviar,
--             nfsibscbscindop, nfsibscbscst, nfsibscbscclasstrib,
--             nfstottribformato, nfsptottribsn, nfsptottribfed,
--             nfsptottribest, nfsptottribmun, nfsvtottribfed,
--             nfsvtottribest, nfsvtottribmun, nfstribissqn,
--             nfstpimunidade, nfstpsusp, nfsnprocesso, nfstpretissqn,
--             nfspiscofinscst, nfsvbcpiscofins, nfspaliqpis,
--             nfspaliqcofins, nfsvpis, nfsvcofins, nfstpretpiscofins,
--             nfsvretcp, nfsvretirrf, nfsvretcsll
--   intermediário  itmid, itmnome, itmcpfcnpj, itmemail, itmtelefone,
--             itmcep, itmlogradouro, itmnumero, itmcomplemento,
--             itmbairro, itmcodigomunicipio
--
-- CONTRATO DE ESCRITA (colunas que a biblioteca atualiza em notafiscal)
--
--   nfsstatus, nfslwstatus, nfslwnotaid, nfslwloteid, nfsidoperacao,
--   nfsnumero, nfschave, nfsrpsserie, nfsrpsnumero, nfsapicodigo,
--   nfsapimensagem, nfsapijson, nfsapisucesso, nfserros,
--   nfsdatahoraevento, nfsdtcancelamento, nfslwocorridoem,
--   nfspdf, nfsxml
--
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP VIEW  IF EXISTS `notafiscal_vw`;
DROP TABLE IF EXISTS `lwnfse_evento`;
DROP TABLE IF EXISTS `notafiscal`;
DROP TABLE IF EXISTS `servico`;
DROP TABLE IF EXISTS `pessoa`;
DROP TABLE IF EXISTS `empresa`;
DROP TABLE IF EXISTS `apiDetalhe`;
DROP TABLE IF EXISTS `api`;

SET FOREIGN_KEY_CHECKS = 1;


-- =====================================================================
-- 1. CONFIGURAÇÃO DAS APIs
-- =====================================================================
--
-- A biblioteca lê todos os seus parâmetros daqui, nunca de constante no
-- código. api_id 5 = API LideraNota (registro inserido na seção 8).

CREATE TABLE `api` (
  `apiid`        INT AUTO_INCREMENT PRIMARY KEY,
  `apinome`      VARCHAR(60)  NOT NULL,
  `apidescricao` VARCHAR(255) NULL,
  `apiativa`     TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY `uq_api_nome` (`apinome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `apiDetalhe` (
  `apdid`        INT AUTO_INCREMENT PRIMARY KEY,
  `apd_apiid`    INT          NOT NULL,
  `apdparametro` VARCHAR(60)  NOT NULL,
  `apdvalor`     TEXT         NULL,
  `apdobs`       VARCHAR(255) NULL,
  UNIQUE KEY `uq_apd` (`apd_apiid`, `apdparametro`),
  CONSTRAINT `fk_apd_api` FOREIGN KEY (`apd_apiid`)
    REFERENCES `api` (`apiid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- 2. EMPRESA (prestador)
-- =====================================================================
--
-- O CNPJ do prestador NÃO vai no payload: a API LideraNota o deduz do token.
-- Ele fica aqui para a tela e para o caso de multiempresa.

CREATE TABLE `empresa` (
  `empid`          INT AUTO_INCREMENT PRIMARY KEY,
  `empnome`        VARCHAR(150) NOT NULL,
  `empfantasia`    VARCHAR(150) NULL,
  -- VARCHAR, não numérico: desde julho/2026 o CNPJ pode ter letras nas
  -- 12 primeiras posições (IN RFB 2229/2024).
  `empcnpj`        VARCHAR(18)  NOT NULL,
  `empim`          VARCHAR(20)  NULL COMMENT 'inscricao municipal',
  `emplogradouro`  VARCHAR(150) NULL,
  `empnumero`      VARCHAR(10)  NULL,
  `empcomplemento` VARCHAR(60)  NULL,
  `empbairro`      VARCHAR(80)  NULL,
  `empmunicipio`   VARCHAR(80)  NULL,
  `empcodmunicipio` CHAR(7)     NULL COMMENT 'IBGE, 7 digitos',
  `empuf`          CHAR(2)      NULL,
  `empcep`         VARCHAR(9)   NULL,
  `empemail`       VARCHAR(120) NULL,
  `emptelefone`    VARCHAR(20)  NULL,
  `empativa`       TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY `uq_emp_cnpj` (`empcnpj`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- 3. PESSOA (cliente / tomador)
-- =====================================================================
--
-- Endereço, telefone e e-mail ficam NA PRÓPRIA LINHA, não em tabelas
-- filhas. Uma NFS-e usa um endereço só, e o N:M do sistema de origem
-- custava um JOIN por nota sem nenhum ganho aqui.
--
-- Os nomes das colunas são os do contrato de leitura: assim a view fica
-- um SELECT direto, sem alias.

CREATE TABLE `pessoa` (
  `pesid`             INT AUTO_INCREMENT PRIMARY KEY,
  `pesnome`           VARCHAR(150) NOT NULL,
  -- Aceita CPF, CNPJ numérico e CNPJ alfanumérico. Guarde como o usuário
  -- digitou; a biblioteca limpa a pontuação antes de enviar.
  `pescpfcnpj`        VARCHAR(18)  NULL,
  `pesim`             VARCHAR(20)  NULL COMMENT 'inscricao municipal',
  `peslogradouro`     VARCHAR(150) NULL,
  `pesnumero`         VARCHAR(10)  NULL,
  `pescomplemento`    VARCHAR(60)  NULL,
  `pesbairro`         VARCHAR(80)  NULL,
  `pesmunicipio`      VARCHAR(80)  NULL,
  `pescodigomunicipio` CHAR(7)     NULL COMMENT 'IBGE, 7 digitos',
  `pesuf`             CHAR(2)      NULL,
  `pescep`            VARCHAR(9)   NULL,
  -- Vazio ou 'Brasil' = nacional. Outro valor liga o tratamento de
  -- tomador no exterior (LWNFSE_COLUNA_PAIS / LWNFSE_PAISES_NACIONAIS).
  `pespais`           VARCHAR(60)  NULL DEFAULT 'Brasil',
  `pesemail`          VARCHAR(120) NULL,
  `pestelefone`       VARCHAR(20)  NULL,
  `pesativo`          TINYINT(1)   NOT NULL DEFAULT 1,
  KEY `idx_pes_nome` (`pesnome`),
  KEY `idx_pes_doc`  (`pescpfcnpj`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- 4. SERVIÇO (catálogo)
-- =====================================================================
--
-- Guarda os três códigos fiscais que a nota exige, para o operador não
-- digitá-los a cada emissão. Ao criar a nota, os valores são COPIADOS
-- para ela: documento fiscal não pode mudar porque o catálogo mudou.

CREATE TABLE `servico` (
  `srvid`          INT AUTO_INCREMENT PRIMARY KEY,
  `srvdescricao`   VARCHAR(255)  NOT NULL,
  -- 6 digitos. Tabela oficial da Sefin; a API LideraNota valida o codigo.
  `srvctncodigo`   VARCHAR(6)    NOT NULL COMMENT 'tributacao nacional',
  -- Ate 3 digitos. Varia por municipio. Vazio = campo omitido na nota.
  `srvctmcodigo`   VARCHAR(3)    NULL COMMENT 'tributacao municipal',
  -- 9 digitos. Se a nota exige o NBS, decide a API LideraNota.
  `srvnbscodigo`   VARCHAR(12)   NULL COMMENT 'NBS',
  `srvvalor`       DECIMAL(15,2) NULL COMMENT 'valor sugerido',
  `srvaliquota`    DECIMAL(7,4)  NULL COMMENT 'aliquota do Simples, em percentual',
  `srviss_retido`  TINYINT(1)    NOT NULL DEFAULT 0,
  `srvinformacoes` TEXT          NULL COMMENT 'texto padrao de obs',
  `srvativo`       TINYINT(1)    NOT NULL DEFAULT 1,
  KEY `idx_srv_desc` (`srvdescricao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- 5. NOTA FISCAL
-- =====================================================================
--
-- Três grupos de colunas:
--   nfs*          dados que VOCÊ preenche antes de emitir
--   nfslw* / nfsapi*  o que a biblioteca grava de volta
--   nfspdf/nfsxml cache dos documentos
--
-- Nunca edite as colunas do segundo grupo na mão.

CREATE TABLE `notafiscal` (
  `nfsid`           INT AUTO_INCREMENT PRIMARY KEY,
  `nfs_empid`       INT           NOT NULL,
  `nfs_pesid`       INT           NOT NULL,
  `nfs_srvid`       INT           NULL COMMENT 'origem dos codigos, so referencia',

  -- ---- dados da emissão -------------------------------------------
  `nfscompetencia`  DATE          NOT NULL COMMENT 'mes de competencia',
  `nfsvalortotal`   DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `nfsdescricao`    TEXT          NOT NULL COMMENT 'descricao do servico',
  `nfsinformacoes`  TEXT          NULL COMMENT 'informacoes complementares',
  `nfscodmunicipio` CHAR(7)       NULL COMMENT 'IBGE do local da prestacao',
  `nfsaliquota`     DECIMAL(7,4)  NULL COMMENT 'aliquota do Simples',
  `nfsiss_retido`   TINYINT(1)    NOT NULL DEFAULT 0,

  -- Códigos CONGELADOS no momento da criação da nota. A view os expõe
  -- como ctncodigo/ctmcodigo/nbscodigo, que é o que a biblioteca lê.
  `nfsctncodigo`    VARCHAR(6)    NULL,
  `nfsctmcodigo`    VARCHAR(3)    NULL,
  `nfsnbscodigo`    VARCHAR(12)   NULL,

  -- ---- campos da nota por coluna (opcionais) ----------------------
  -- Todas NULL e sem DEFAULT: NULL (ou vazio) = não informada, e a nota
  -- sai como sempre saiu. Preenchida, a coluna leva o campo do contrato
  -- só nesta nota e prevalece sobre a apiDetalhe. Os valores vão como
  -- estão, sem conversão nem arredondamento. A biblioteca nunca grava
  -- estas colunas. Mapa completo: docs/estrutura-das-aplicacoes.md, seção 8.
  `nfsregaptribsn`      TINYINT       NULL COMMENT 'emitente.regApTribSN: 1, 2 ou 3; 0 desliga na nota',
  `nfsenviarim`         VARCHAR(3)    NULL COMMENT 'emitente.enviarInscricaoMunicipal: sim ou nao',
  `nfsemitim`           VARCHAR(20)   NULL COMMENT 'emitente.inscricaoMunicipal, 1 a 15 caracteres',
  `nfsibscbsenviar`     VARCHAR(3)    NULL COMMENT 'ibsCbs.enviar: sim ou nao',
  `nfsibscbscindop`     VARCHAR(6)    NULL COMMENT 'ibsCbs.codigoIndicadorOperacao, 6 digitos',
  `nfsibscbscst`        VARCHAR(3)    NULL COMMENT 'ibsCbs.codigoSituacaoTributaria, 3 digitos',
  `nfsibscbscclasstrib` VARCHAR(6)    NULL COMMENT 'ibsCbs.codigoClassificacaoTributaria, 6 digitos',
  `nfstottribformato`   VARCHAR(10)   NULL COMMENT 'valores.totTrib: pTotTribSN, pTotTrib, vTotTrib ou nenhum',
  `nfsptottribsn`       DECIMAL(5,2)  NULL COMMENT 'valores.totTrib.pTotTribSN, percentual',
  `nfsptottribfed`      DECIMAL(5,2)  NULL COMMENT 'valores.totTrib.pTotTrib.pTotTribFed, percentual',
  `nfsptottribest`      DECIMAL(5,2)  NULL COMMENT 'valores.totTrib.pTotTrib.pTotTribEst, percentual',
  `nfsptottribmun`      DECIMAL(5,2)  NULL COMMENT 'valores.totTrib.pTotTrib.pTotTribMun, percentual',
  `nfsvtottribfed`      DECIMAL(15,2) NULL COMMENT 'valores.totTrib.vTotTrib.vTotTribFed, em reais',
  `nfsvtottribest`      DECIMAL(15,2) NULL COMMENT 'valores.totTrib.vTotTrib.vTotTribEst, em reais',
  `nfsvtottribmun`      DECIMAL(15,2) NULL COMMENT 'valores.totTrib.vTotTrib.vTotTribMun, em reais',
  `nfstribissqn`        TINYINT       NULL COMMENT 'valores.tribISSQN: 1, 2 ou 4',
  `nfstpimunidade`      TINYINT       NULL COMMENT 'valores.tpImunidade: 1 a 5',
  `nfstpsusp`           TINYINT       NULL COMMENT 'valores.exigSusp.tpSusp: 1 ou 2',
  `nfsnprocesso`        VARCHAR(30)   NULL COMMENT 'valores.exigSusp.nProcesso, 30 digitos',
  `nfstpretissqn`       TINYINT       NULL COMMENT 'valores.tpRetISSQN: 1, 2 ou 3; preenchida, issRetido nao vai',
  `nfspiscofinscst`     VARCHAR(2)    NULL COMMENT 'valores.tribFed.piscofins.CST, 2 digitos',
  `nfsvbcpiscofins`     DECIMAL(15,2) NULL COMMENT 'valores.tribFed.piscofins.vBCPisCofins, em reais',
  `nfspaliqpis`         DECIMAL(4,2)  NULL COMMENT 'valores.tribFed.piscofins.pAliqPis, percentual',
  `nfspaliqcofins`      DECIMAL(4,2)  NULL COMMENT 'valores.tribFed.piscofins.pAliqCofins, percentual',
  `nfsvpis`             DECIMAL(15,2) NULL COMMENT 'valores.tribFed.piscofins.vPis, em reais',
  `nfsvcofins`          DECIMAL(15,2) NULL COMMENT 'valores.tribFed.piscofins.vCofins, em reais',
  `nfstpretpiscofins`   TINYINT       NULL COMMENT 'valores.tribFed.piscofins.tpRetPisCofins: 0 a 9',
  `nfsvretcp`           DECIMAL(15,2) NULL COMMENT 'valores.tribFed.vRetCP, em reais',
  `nfsvretirrf`         DECIMAL(15,2) NULL COMMENT 'valores.tribFed.vRetIRRF, em reais',
  `nfsvretcsll`         DECIMAL(15,2) NULL COMMENT 'valores.tribFed.vRetCSLL, em reais',
  -- Intermediário: outra pessoa do mesmo cadastro, escolhida por lookup
  -- no formulário da nota, como o tomador. A view a expõe com os alias itm*.
  `nfs_itmpesid`        INT           NULL COMMENT 'intermediario, pessoa.pesid',

  -- ---- controle local ---------------------------------------------
  -- 'Gerada' -> pronta para emitir. A biblioteca só considera pendente
  -- a nota cujo nfsstatus NÃO esteja em Autorizado/Cancelado/Cancelada.
  `nfsstatus`       VARCHAR(40)   NOT NULL DEFAULT 'Gerada',
  `nfsdtcadastro`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,

  -- ---- preenchido pela biblioteca ---------------------------------
  `nfslwstatus`     VARCHAR(30)   NULL COMMENT 'status cru da API LideraNota',
  `nfslwnotaid`     CHAR(36)      NULL COMMENT 'UUID da nota na API LideraNota',
  `nfslwloteid`     CHAR(36)      NULL,
  `nfsidoperacao`   VARCHAR(64)   NULL COMMENT 'chave de idempotencia',
  `nfsnumero`       VARCHAR(20)   NULL COMMENT 'numero da NFS-e',
  `nfschave`        VARCHAR(60)   NULL COMMENT 'chave de acesso, 50 posicoes alfanumericas',
  `nfsrpsserie`     VARCHAR(10)   NULL,
  `nfsrpsnumero`    INT           NULL,
  `nfsapicodigo`    VARCHAR(45)   NULL COMMENT 'codigo de erro da API',
  `nfsapimensagem`  TEXT          NULL,
  `nfsapijson`      LONGTEXT      NULL COMMENT 'resposta completa; traz autorizadaEm',
  `nfsapisucesso`   TINYINT(1)    NULL,
  `nfserros`        TEXT          NULL,
  `nfsdatahoraevento` DATETIME    NULL COMMENT 'ultimo evento aplicado',
  `nfsdtcancelamento` DATETIME    NULL,
  -- UTC com microssegundos. NÃO converter para hora local: é comparada
  -- com o ocorridoEm dos eventos seguintes para descartar webhook
  -- reentregue fora de ordem.
  `nfslwocorridoem` CHAR(26)      NULL,

  -- ---- cache dos documentos ---------------------------------------
  `nfspdf`          LONGTEXT      NULL COMMENT 'DANFSe em base64',
  `nfsxml`          LONGTEXT      NULL COMMENT 'XML como a Sefin assinou',

  KEY `idx_nfs_emp`    (`nfs_empid`),
  KEY `idx_nfs_pes`    (`nfs_pesid`),
  KEY `idx_nfs_status` (`nfsstatus`),
  KEY `idx_nfs_comp`   (`nfscompetencia`),
  -- A busca do webhook entra por estas duas.
  KEY `idx_nfs_notaid` (`nfslwnotaid`),
  KEY `idx_nfs_idop`   (`nfsidoperacao`),
  KEY `idx_nfs_itm`    (`nfs_itmpesid`),
  CONSTRAINT `fk_nfs_emp` FOREIGN KEY (`nfs_empid`) REFERENCES `empresa` (`empid`),
  CONSTRAINT `fk_nfs_pes` FOREIGN KEY (`nfs_pesid`) REFERENCES `pessoa` (`pesid`),
  CONSTRAINT `fk_nfs_srv` FOREIGN KEY (`nfs_srvid`) REFERENCES `servico` (`srvid`),
  CONSTRAINT `fk_nfs_itm` FOREIGN KEY (`nfs_itmpesid`) REFERENCES `pessoa` (`pesid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- 6. EVENTOS DE WEBHOOK (opcional)
-- =====================================================================
--
-- Deduplicação por eventoId e rastro de auditoria. A blank de webhook
-- detecta a tabela sozinha: sem ela, segue sem deduplicar — os efeitos
-- já são idempotentes, o que se perde é o histórico.

CREATE TABLE `lwnfse_evento` (
  `evt_eventoid`   CHAR(36)     NOT NULL PRIMARY KEY,
  `evt_notaid`     CHAR(36)     NULL,
  `evt_nfsid`      INT          NULL,
  `evt_tipo`       VARCHAR(30)  NULL,
  `evt_ocorridoem` CHAR(26)     NULL COMMENT 'UTC',
  `evt_recebidoem` DATETIME     NOT NULL,
  `evt_resultado`  VARCHAR(255) NULL,
  KEY `idx_evt_nfsid`  (`evt_nfsid`),
  KEY `idx_evt_notaid` (`evt_notaid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================================
-- 7. VIEW DE LEITURA
-- =====================================================================
--
-- É o único ponto que a biblioteca enxerga para ler. Os alias de
-- ctncodigo/ctmcodigo/nbscodigo saem das colunas congeladas na nota.
--
-- O tomador vem por JOIN com pessoa. Se você precisar que a nota guarde
-- o tomador como estava na emissão (rigor fiscal), copie os campos para
-- colunas nfspes* e troque o JOIN por elas aqui.
--
-- As colunas opcionais da nota chegam pela nf.*. O intermediário vem por
-- LEFT JOIN com pessoa (alias i), com os alias itm*: LEFT JOIN mantém uma
-- linha por nota, com ou sem intermediário. Nota sem intermediário traz
-- itmid NULL, e a biblioteca não envia o grupo. O retrato da emissão vale
-- para ele como para o tomador.

CREATE OR REPLACE VIEW `notafiscal_vw` AS
SELECT nf.*,
       nf.`nfsctncodigo` AS `ctncodigo`,
       nf.`nfsctmcodigo` AS `ctmcodigo`,
       nf.`nfsnbscodigo` AS `nbscodigo`,
       p.`pesid`, p.`pesnome`, p.`pescpfcnpj`, p.`pesim`,
       p.`peslogradouro`, p.`pesnumero`, p.`pescomplemento`, p.`pesbairro`,
       p.`pesmunicipio`, p.`pescodigomunicipio`, p.`pesuf`, p.`pescep`,
       p.`pespais`, p.`pesemail`, p.`pestelefone`,
       e.`empnome`, e.`empcnpj`, e.`empfantasia`,
       i.`pesid` AS `itmid`,
       i.`pesnome` AS `itmnome`,
       i.`pescpfcnpj` AS `itmcpfcnpj`,
       i.`pesemail` AS `itmemail`,
       i.`pestelefone` AS `itmtelefone`,
       i.`pescep` AS `itmcep`,
       i.`peslogradouro` AS `itmlogradouro`,
       i.`pesnumero` AS `itmnumero`,
       i.`pescomplemento` AS `itmcomplemento`,
       i.`pesbairro` AS `itmbairro`,
       i.`pescodigomunicipio` AS `itmcodigomunicipio`
  FROM `notafiscal` nf
  JOIN `pessoa`  p ON nf.`nfs_pesid` = p.`pesid`
  JOIN `empresa` e ON nf.`nfs_empid` = e.`empid`
  LEFT JOIN `pessoa` i ON nf.`nfs_itmpesid` = i.`pesid`;


-- =====================================================================
-- 8. CONFIGURAÇÃO INICIAL
-- =====================================================================

INSERT INTO `api` (`apiid`, `apinome`, `apidescricao`) VALUES
  (5, 'lwnfse', 'API de emissao de NFS-e Nacional');

INSERT INTO `apiDetalhe` (`apd_apiid`, `apdparametro`, `apdvalor`, `apdobs`) VALUES
  -- ---- obrigatórias ------------------------------------------------
  (5, 'LWNFSE_AMBIENTE',     'homologacao', 'homologacao ou producao'),
  (5, 'LWNFSE_URL_BASE',     '',            'URL de producao, https://'),
  (5, 'LWNFSE_TOKEN_API',    '',            'token de producao; NUNCA versionar'),
  (5, 'LWNFSE_URL_BASE_HOMOLOGACAO', '',    'URL de homologacao'),
  (5, 'LWNFSE_TOKEN_API_HOMOLOGACAO', '',   'token de homologacao'),
  (5, 'LWNFSE_TOKEN_WEBHOOK', '',           'cabecalho X-Lwnfse-Token'),

  -- ---- identificação ----------------------------------------------
  (5, 'LWNFSE_PREFIXO_ID_OPERACAO', 'LW-NFS-', 'prefixo da chave de idempotencia'),

  -- ---- regime tributário ------------------------------------------
  (5, 'LWNFSE_REG_AP_TRIB_SN', '0',        '0=nao optante ou nao configurado, 1=ME/EPP que apura o ISSQN pelo Simples, 2 ou 3=ME/EPP que apura o ISSQN fora do Simples'),
  (5, 'LWNFSE_ALIQUOTA_SIMPLES', '',       'so com issRetido e optante'),
  (5, 'LWNFSE_ISS_RETIDO',     '0',        'padrao quando a nota nao disser'),

  -- ---- lote e rede -------------------------------------------------
  (5, 'LWNFSE_LOTE_MAXIMO',    '500',      'maximo por requisicao'),
  (5, 'LWNFSE_TENTATIVAS',     '3',        'retentativas em erro transitorio'),
  (5, 'LWNFSE_PAUSA_MICROSSEGUNDOS', '250000', 'pausa entre chamadas'),
  (5, 'LWNFSE_ESPERA_SEGUNDOS', '30',      'espera base entre retentativas'),

  -- ---- fuso (banco em UTC) ----------------------------------------
  (5, 'LWNFSE_TIMEZONE',       '',         'vazio = NOW() do MySQL; ex.: America/Sao_Paulo'),

  -- ---- exigências opcionais ---------------------------------------
  (5, 'LWNFSE_SERVICOS_PERMITIDOS', '',    'lista branca de codigos, separada por virgula'),
  (5, 'LWNFSE_COLUNA_RETENCAO', 'nfsiss_retido', 'coluna de ISS retido'),
  (5, 'LWNFSE_COLUNA_PAIS',    'pespais',  'coluna do pais do tomador'),
  (5, 'LWNFSE_PAISES_NACIONAIS', 'Brasil,BR,BRASIL', 'grafias que contam como Brasil'),

  -- ---- dados fiscais do prestador na nota (todas DESLIGADAS) -------
  -- Ligada, a chave envia o dado na nota, e ele prevalece sobre o
  -- cadastro do prestador na LideraNota so para aquela nota. Desligadas,
  -- a requisicao e exatamente a de antes. Ver docs/estrutura-das-aplicacoes.md.
  (5, 'LWNFSE_ENVIAR_REG_AP_TRIB_SN', '0', '1 = envia emitente.regApTribSN com LWNFSE_REG_AP_TRIB_SN (1, 2 ou 3; so ME/EPP)'),
  (5, 'LWNFSE_ENVIAR_IM',      '',         'vazio = desligada; sim = envia a IM (LWNFSE_INSCRICAO_MUNICIPAL ou a do cadastro); nao = nao envia'),
  (5, 'LWNFSE_INSCRICAO_MUNICIPAL', '',    'IM enviada com LWNFSE_ENVIAR_IM = sim; 1 a 15 caracteres, como esta'),
  (5, 'LWNFSE_IBSCBS_ENVIAR',  '',         'vazio = desligada; sim / nao = envia ibsCbs.enviar true / false'),
  (5, 'LWNFSE_TOT_TRIB_FORMATO', '',       'vazio ou 0 = desligada; pTotTribSN, pTotTrib ou vTotTrib (um so formato)'),
  (5, 'LWNFSE_P_TOT_TRIB_SN',  '',         'percentual do Simples, ponto e ate 2 casas (ex.: 6.00)'),
  (5, 'LWNFSE_P_TOT_TRIB_FED', '',         'percentual federal (formato pTotTrib)'),
  (5, 'LWNFSE_P_TOT_TRIB_EST', '',         'percentual estadual (formato pTotTrib)'),
  (5, 'LWNFSE_P_TOT_TRIB_MUN', '',         'percentual municipal (formato pTotTrib)'),
  (5, 'LWNFSE_COLUNAS_V_TOT_TRIB', '',     'formato vTotTrib: colunas da nota em reais, federal,estadual,municipal'),

  -- ---- cancelamento e documentos ----------------------------------
  (5, 'LWNFSE_MOTIVO_PADRAO',  '',         'texto de 15 a 255 caracteres'),
  (5, 'LWNFSE_BAIXAR_DANFSE',  '1',        'baixar DANFSe junto com o XML');


-- =====================================================================
-- 9. DADOS DE EXEMPLO
-- =====================================================================
-- Apague antes de entregar ao cliente. Todos os dados abaixo são
-- FICTÍCIOS: o CNPJ do prestador é um marcador inválido (o prestador real
-- vem do token, não deste campo); 11.222.333/0001-81 e 123.456.789-09 são
-- documentos de exemplo de uso consagrado, sem titular.

INSERT INTO `empresa`
  (`empnome`, `empfantasia`, `empcnpj`, `empim`, `emplogradouro`, `empnumero`,
   `empbairro`, `empmunicipio`, `empcodmunicipio`, `empuf`, `empcep`, `empemail`)
VALUES
  ('EMPRESA MODELO LTDA', 'Empresa Modelo', '00.000.000/0000-00', '1234567',
   'Rua Exemplo', '100', 'Centro', 'Belo Horizonte', '3106200', 'MG',
   '30100-000', 'financeiro@example.com');

INSERT INTO `pessoa`
  (`pesnome`, `pescpfcnpj`, `peslogradouro`, `pesnumero`, `pesbairro`,
   `pesmunicipio`, `pescodigomunicipio`, `pesuf`, `pescep`, `pespais`,
   `pesemail`, `pestelefone`)
VALUES
  ('CLIENTE EXEMPLO LTDA', '11.222.333/0001-81', 'Av. Teste', '500', 'Savassi',
   'Belo Horizonte', '3106200', 'MG', '30130-010', 'Brasil',
   'contato@example.com', '3100000000'),
  -- CPF fictício de exemplo (123.456.789-09), sem titular.
  ('PESSOA FISICA EXEMPLO', '123.456.789-09', 'Rua Exemplo', '42', 'Centro',
   'Contagem', '3118601', 'MG', '32000-000', 'Brasil',
   'pessoa@example.com', '3100000001');

INSERT INTO `servico`
  (`srvdescricao`, `srvctncodigo`, `srvctmcodigo`, `srvnbscodigo`,
   `srvvalor`, `srviss_retido`)
VALUES
  ('Desenvolvimento e licenciamento de software sob encomenda',
   '010501', '001', '115011000', 1500.00, 0),
  ('Suporte tecnico e manutencao de sistemas',
   '010601', '001', '115021000', 450.00, 0);

INSERT INTO `notafiscal`
  (`nfs_empid`, `nfs_pesid`, `nfs_srvid`, `nfscompetencia`, `nfsvalortotal`,
   `nfsdescricao`, `nfscodmunicipio`, `nfsiss_retido`,
   `nfsctncodigo`, `nfsctmcodigo`, `nfsnbscodigo`, `nfsstatus`)
SELECT 1, p.`pesid`, s.`srvid`, '2026-11-30', s.`srvvalor`,
       s.`srvdescricao`, '3106200', s.`srviss_retido`,
       s.`srvctncodigo`, s.`srvctmcodigo`, s.`srvnbscodigo`, 'Gerada'
  FROM `pessoa` p
  JOIN `servico` s ON s.`srvid` = 1
 WHERE p.`pesid` IN (1, 2);


-- =====================================================================
-- 10. CONFERÊNCIAS
-- =====================================================================
--
-- As consultas a information_schema (10.1, 10.3 e 10.5) não dependem do
-- banco selecionado: mostram o banco na coluna `banco`, uma linha por
-- banco que tenha a notafiscal_vw. Confira a linha do banco do sistema.
-- Elas leem information_schema por uma subconsulta no FROM, sem
-- DATABASE(): o phpMyAdmin executa no contexto information_schema a
-- consulta que cita essas tabelas no FROM principal, e aí DATABASE()
-- devolveria information_schema, as contagens dariam 0 e as consultas
-- seguintes não achariam a view. Assim o resultado é o mesmo no cliente
-- mysql e no phpMyAdmin.

-- 10.1 notafiscal tem de ser gravável; a view é só leitura.
SELECT banco, objeto, gravavel
  FROM (SELECT TABLE_SCHEMA AS banco, TABLE_NAME AS objeto,
               IS_UPDATABLE AS gravavel
          FROM information_schema.VIEWS
         WHERE TABLE_NAME = 'notafiscal_vw') AS conferencia
 ORDER BY banco;

-- 10.2 Uma linha por nota: as duas contagens têm de bater.
SELECT COUNT(*) AS linhas, COUNT(DISTINCT nfsid) AS notas FROM `notafiscal_vw`;

-- 10.3 Todas as colunas do contrato de leitura existem na view?
--      Tem de devolver 32. Sem linha do seu banco, a view não existe
--      nele ou não tem nenhuma dessas colunas.
SELECT banco, colunas_do_contrato
  FROM (SELECT TABLE_SCHEMA AS banco, COUNT(*) AS colunas_do_contrato
          FROM information_schema.COLUMNS
         WHERE TABLE_NAME = 'notafiscal_vw'
           AND COLUMN_NAME IN (
     'nfsid','nfscompetencia','nfsvalortotal','nfsdescricao','nfscodmunicipio',
     'nfsaliquota','nfsinformacoes','nfsiss_retido','nfsstatus','nfslwstatus',
     'nfslwnotaid','nfslwloteid','nfsidoperacao','nfsnumero','nfsdatahoraevento',
     'nfsapijson','nfspdf','nfsxml',
     'pesid','pesnome','pescpfcnpj','pesemail','pestelefone','pespais',
     'peslogradouro','pesnumero','pescomplemento','pesbairro','pescep',
     'pescodigomunicipio','ctncodigo','ctmcodigo')
         GROUP BY TABLE_SCHEMA) AS conferencia
 ORDER BY banco;

-- 10.4 Notas prontas para emitir.
SELECT nfsid, nfsstatus, nfscompetencia, nfsvalortotal, pesnome
  FROM `notafiscal_vw`
 WHERE nfsstatus NOT IN ('Autorizado','Cancelado','Cancelada')
 ORDER BY nfsid;

-- 10.5 Quais colunas OPCIONAIS da nota a view expõe? Nenhuma é exigida:
--      a consulta só lista. A view deste DDL expõe as 41 (30 da nota e os
--      11 alias do intermediário); a de um sistema existente expõe as que
--      ele quiser usar. Coluna fora da lista = campo enviado como sempre.
SELECT banco, coluna_opcional
  FROM (SELECT TABLE_SCHEMA AS banco, COLUMN_NAME AS coluna_opcional,
               ORDINAL_POSITION AS posicao
          FROM information_schema.COLUMNS
         WHERE TABLE_NAME = 'notafiscal_vw'
           AND COLUMN_NAME IN (
     'nfsregaptribsn','nfsenviarim','nfsemitim','nfsibscbsenviar',
     'nfsibscbscindop','nfsibscbscst','nfsibscbscclasstrib',
     'nfstottribformato','nfsptottribsn','nfsptottribfed','nfsptottribest',
     'nfsptottribmun','nfsvtottribfed','nfsvtottribest','nfsvtottribmun',
     'nfstribissqn','nfstpimunidade','nfstpsusp','nfsnprocesso',
     'nfstpretissqn','nfspiscofinscst','nfsvbcpiscofins','nfspaliqpis',
     'nfspaliqcofins','nfsvpis','nfsvcofins','nfstpretpiscofins',
     'nfsvretcp','nfsvretirrf','nfsvretcsll',
     'itmid','itmnome','itmcpfcnpj','itmemail','itmtelefone','itmcep',
     'itmlogradouro','itmnumero','itmcomplemento','itmbairro',
     'itmcodigomunicipio')) AS conferencia
 ORDER BY banco, posicao;
