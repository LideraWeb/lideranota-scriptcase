-- =====================================================================
-- migracao-1.1.0.sql — leva o banco ao esquema do kit de integração
-- LideraNota 1.1.0 (campos da nota por coluna e intermediário)
--
-- Serve às duas origens do guia docs/migracao.md:
--   (A) biblioteca anterior ao kit, versões 2026-11-03.1 a 2026-11-16.1-core
--   (B) kit 1.0.0
--
-- ANTES DE RODAR: faça uma cópia do banco. Leia docs/migracao.md, seção 2.
--
-- O script pressupõe as tabelas do DDL do kit (notafiscal, pessoa,
-- apiDetalhe, com api_id 5 para a API LideraNota). Num sistema que expõe
-- as próprias tabelas pelas views notafiscal_vw e notafiscal, acrescente
-- as colunas à SUA tabela de notas e os alias à SUA view (guia, seção 2).
--
-- Pode rodar mais de uma vez: cada coluna, o índice e a chave estrangeira
-- só são criados se faltarem; a view é recriada; as chaves da apiDetalhe
-- entram com INSERT IGNORE e nenhum valor existente é sobrescrito.
-- Nenhuma coluna existente é alterada ou apagada.
--
-- MySQL 5.7+ / MariaDB 10.3+.
-- =====================================================================

SET NAMES utf8mb4;


-- =====================================================================
-- 1. COLUNA DE ORDENAÇÃO DO WEBHOOK (origem A sem ela)
-- =====================================================================
--
-- nfslwocorridoem guarda o ocorridoEm do último evento aplicado, em UTC.
-- Sem ela a ordenação dos eventos cai na posição do status.

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfslwocorridoem') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfslwocorridoem` CHAR(26) NULL',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;


-- =====================================================================
-- 2. CAMPOS DA NOTA POR COLUNA (opcionais, NULL e sem DEFAULT)
-- =====================================================================
--
-- NULL = não informada: a nota sai exatamente como antes. Os tipos e
-- comentários são os de banco/lwnfse_core.sql. Uma coluna que já exista
-- com o mesmo nome (por exemplo, uma coluna própria de valores do
-- vTotTrib) é mantida como está.

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsregaptribsn') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsregaptribsn` TINYINT       NULL COMMENT ''emitente.regApTribSN: 1, 2 ou 3; 0 desliga na nota''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsenviarim') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsenviarim` VARCHAR(3)    NULL COMMENT ''emitente.enviarInscricaoMunicipal: sim ou nao''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsemitim') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsemitim` VARCHAR(20)   NULL COMMENT ''emitente.inscricaoMunicipal, 1 a 15 caracteres''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsibscbsenviar') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsibscbsenviar` VARCHAR(3)    NULL COMMENT ''ibsCbs.enviar: sim ou nao''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsibscbscindop') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsibscbscindop` VARCHAR(6)    NULL COMMENT ''ibsCbs.codigoIndicadorOperacao, 6 digitos''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsibscbscst') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsibscbscst` VARCHAR(3)    NULL COMMENT ''ibsCbs.codigoSituacaoTributaria, 3 digitos''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsibscbscclasstrib') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsibscbscclasstrib` VARCHAR(6)    NULL COMMENT ''ibsCbs.codigoClassificacaoTributaria, 6 digitos''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfstottribformato') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfstottribformato` VARCHAR(10)   NULL COMMENT ''valores.totTrib: pTotTribSN, pTotTrib, vTotTrib ou nenhum''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsptottribsn') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsptottribsn` DECIMAL(5,2)  NULL COMMENT ''valores.totTrib.pTotTribSN, percentual''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsptottribfed') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsptottribfed` DECIMAL(5,2)  NULL COMMENT ''valores.totTrib.pTotTrib.pTotTribFed, percentual''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsptottribest') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsptottribest` DECIMAL(5,2)  NULL COMMENT ''valores.totTrib.pTotTrib.pTotTribEst, percentual''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsptottribmun') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsptottribmun` DECIMAL(5,2)  NULL COMMENT ''valores.totTrib.pTotTrib.pTotTribMun, percentual''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvtottribfed') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvtottribfed` DECIMAL(15,2) NULL COMMENT ''valores.totTrib.vTotTrib.vTotTribFed, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvtottribest') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvtottribest` DECIMAL(15,2) NULL COMMENT ''valores.totTrib.vTotTrib.vTotTribEst, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvtottribmun') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvtottribmun` DECIMAL(15,2) NULL COMMENT ''valores.totTrib.vTotTrib.vTotTribMun, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfstribissqn') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfstribissqn` TINYINT       NULL COMMENT ''valores.tribISSQN: 1, 2 ou 4''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfstpimunidade') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfstpimunidade` TINYINT       NULL COMMENT ''valores.tpImunidade: 1 a 5''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfstpsusp') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfstpsusp` TINYINT       NULL COMMENT ''valores.exigSusp.tpSusp: 1 ou 2''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsnprocesso') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsnprocesso` VARCHAR(30)   NULL COMMENT ''valores.exigSusp.nProcesso, 30 digitos''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfstpretissqn') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfstpretissqn` TINYINT       NULL COMMENT ''valores.tpRetISSQN: 1, 2 ou 3; preenchida, issRetido nao vai''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfspiscofinscst') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfspiscofinscst` VARCHAR(2)    NULL COMMENT ''valores.tribFed.piscofins.CST, 2 digitos''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvbcpiscofins') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvbcpiscofins` DECIMAL(15,2) NULL COMMENT ''valores.tribFed.piscofins.vBCPisCofins, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfspaliqpis') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfspaliqpis` DECIMAL(4,2)  NULL COMMENT ''valores.tribFed.piscofins.pAliqPis, percentual''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfspaliqcofins') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfspaliqcofins` DECIMAL(4,2)  NULL COMMENT ''valores.tribFed.piscofins.pAliqCofins, percentual''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvpis') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvpis` DECIMAL(15,2) NULL COMMENT ''valores.tribFed.piscofins.vPis, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvcofins') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvcofins` DECIMAL(15,2) NULL COMMENT ''valores.tribFed.piscofins.vCofins, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfstpretpiscofins') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfstpretpiscofins` TINYINT       NULL COMMENT ''valores.tribFed.piscofins.tpRetPisCofins: 0 a 9''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvretcp') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvretcp` DECIMAL(15,2) NULL COMMENT ''valores.tribFed.vRetCP, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvretirrf') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvretirrf` DECIMAL(15,2) NULL COMMENT ''valores.tribFed.vRetIRRF, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfsvretcsll') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfsvretcsll` DECIMAL(15,2) NULL COMMENT ''valores.tribFed.vRetCSLL, em reais''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND COLUMN_NAME = 'nfs_itmpesid') = 0,
  'ALTER TABLE `notafiscal` ADD COLUMN `nfs_itmpesid` INT           NULL COMMENT ''intermediario, pessoa.pesid''',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;


-- =====================================================================
-- 3. ÍNDICE E CHAVE ESTRANGEIRA DO INTERMEDIÁRIO
-- =====================================================================

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND INDEX_NAME = 'idx_nfs_itm') = 0,
  'ALTER TABLE `notafiscal` ADD KEY `idx_nfs_itm` (`nfs_itmpesid`)',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;

SET @lw_passo = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notafiscal'
                      AND CONSTRAINT_NAME = 'fk_nfs_itm') = 0,
  'ALTER TABLE `notafiscal` ADD CONSTRAINT `fk_nfs_itm` FOREIGN KEY (`nfs_itmpesid`) REFERENCES `pessoa` (`pesid`)',
  'DO 0');
PREPARE lw_comando FROM @lw_passo; EXECUTE lw_comando; DEALLOCATE PREPARE lw_comando;


-- =====================================================================
-- 4. VIEW DE LEITURA (a mesma de banco/lwnfse_core.sql)
-- =====================================================================
--
-- Recriada com nf.* (traz as colunas novas) e o LEFT JOIN do
-- intermediário. Se a sua view tem colunas próprias, não rode esta
-- seção: acrescente à sua view o LEFT JOIN e os alias itm* (guia, seção 2).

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
-- 5. CHAVES DA apiDetalhe (origem A sem elas)
-- =====================================================================
--
-- As chaves dos dados fiscais do prestador na nota, todas DESLIGADAS.
-- Quem vem do kit 1.0.0 já as tem: o INSERT IGNORE não muda nada nem
-- sobrescreve valor configurado (a chave única é apd_apiid + apdparametro).
-- O kit 1.1.0 não cria chave nova.

INSERT IGNORE INTO `apiDetalhe` (`apd_apiid`, `apdparametro`, `apdvalor`, `apdobs`) VALUES
  (5, 'LWNFSE_ENVIAR_REG_AP_TRIB_SN', '0', '1 = envia emitente.regApTribSN com LWNFSE_REG_AP_TRIB_SN (1, 2 ou 3; so ME/EPP)'),
  (5, 'LWNFSE_ENVIAR_IM',      '',         'vazio = desligada; sim = envia a IM (LWNFSE_INSCRICAO_MUNICIPAL ou a do cadastro); nao = nao envia'),
  (5, 'LWNFSE_INSCRICAO_MUNICIPAL', '',    'IM enviada com LWNFSE_ENVIAR_IM = sim; 1 a 15 caracteres, como esta'),
  (5, 'LWNFSE_IBSCBS_ENVIAR',  '',         'vazio = desligada; sim / nao = envia ibsCbs.enviar true / false'),
  (5, 'LWNFSE_TOT_TRIB_FORMATO', '',       'vazio ou 0 = desligada; pTotTribSN, pTotTrib ou vTotTrib (um so formato)'),
  (5, 'LWNFSE_P_TOT_TRIB_SN',  '',         'percentual do Simples, ponto e ate 2 casas (ex.: 6.00)'),
  (5, 'LWNFSE_P_TOT_TRIB_FED', '',         'percentual federal (formato pTotTrib)'),
  (5, 'LWNFSE_P_TOT_TRIB_EST', '',         'percentual estadual (formato pTotTrib)'),
  (5, 'LWNFSE_P_TOT_TRIB_MUN', '',         'percentual municipal (formato pTotTrib)'),
  (5, 'LWNFSE_COLUNAS_V_TOT_TRIB', '',     'formato vTotTrib: colunas da nota em reais, federal,estadual,municipal');


-- =====================================================================
-- 6. CONFERÊNCIAS (as mesmas 10.2, 10.3 e 10.5 de banco/lwnfse_core.sql)
-- =====================================================================
--
-- As duas últimas mostram o banco na coluna `banco`, uma linha por banco
-- que tenha a notafiscal_vw: confira a linha do banco do sistema. Sem
-- DATABASE(), dão o mesmo resultado no cliente mysql e no phpMyAdmin
-- (ver a seção 10 de banco/lwnfse_core.sql).

-- Uma linha por nota: as duas contagens têm de bater.
SELECT COUNT(*) AS linhas, COUNT(DISTINCT nfsid) AS notas FROM `notafiscal_vw`;

-- Colunas obrigatórias do contrato de leitura: tem de devolver 32.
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

-- Colunas opcionais expostas pela view: com a view acima, 41.
SELECT banco, colunas_opcionais
  FROM (SELECT TABLE_SCHEMA AS banco, COUNT(*) AS colunas_opcionais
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
     'itmcodigomunicipio')
         GROUP BY TABLE_SCHEMA) AS conferencia
 ORDER BY banco;
