# Changelog

Todas as mudanças relevantes do kit ficam registradas aqui, da mais nova
para a mais antiga. Cada entrada diz a versão da API que motivou a mudança.

## [1.2.0]

Exige a API LideraNota `v0.15.0` ou superior (máxima testada: `v0.16.0`).
Versão minor: nenhuma coluna, chave nova ou mudança de esquema. O kit
deixa de recusar antes do envio o que a API e a Sefin decidem e deixa de
arredondar números. Toda nota que a versão anterior enviava sai igual,
exceto a com número fora do formato do contrato, que ela arredondava ou
convertia (`3.4567` ia como 3,46; `.50` ia como 0,5) e que agora é
recusada (ver abaixo).

### Origem (API `v0.16.0`)

A partir da `v0.16.0`, a API LideraNota deixa para a Sefin as regras
fiscais de presença, de faixa e de dígito verificador e passa a validar
só o formato e a estrutura do contrato. O kit fazia as mesmas conferências antes do envio
e ficava mais restrito que a API: barrava nota que a Sefin aceitaria. Além
disso, arredondava em silêncio o valor do serviço e a alíquota do Simples.

### Mudança de comportamento

- **Regras locais retiradas.** O kit deixa de recusar antes do envio:
  - CPF/CNPJ do tomador com dígito verificador inválido (o formato
    continua conferido: 11 dígitos, ou 14 caracteres com os 2 últimos
    numéricos);
  - código de tributação municipal `000` (vai como está) ou vazio (passa
    a ser omitido da nota); mais de 3 dígitos continua recusado;
  - valor do serviço menor que 0,01 (`0` vai; negativo continua
    recusado, por formato);
  - alíquota do Simples fora da faixa de 1,8 a 5 (o formato continua
    conferido);
  - ISS retido de prestador que apura o ISSQN pelo Simples sem a alíquota
    (a nota vai sem ela) e ISS retido com `LWNFSE_REG_AP_TRIB_SN` vazia (a
    alíquota não vai);
  - ISS retido sem tomador ou sem endereço do tomador, e tomador com CNPJ
    sem endereço (o endereço continua indo completo ou não indo);
  - percentual do `totTrib` vindo da `apiDetalhe` acima de 100 (fica o
    formato: até 3 dígitos antes do ponto e até 2 casas, como nas colunas
    da nota).

  Essas notas seguem para a API. Com a API abaixo de `v0.16.0`, ela
  recusa a nota na hora, com o campo e a mensagem dela; a partir da
  `v0.16.0`, a nota segue para a Sefin, e a autorização ou a rejeição
  chega pela consulta e pelo webhook. A condição de envio da alíquota do Simples
  não muda: só com ISS retido e `LWNFSE_REG_AP_TRIB_SN = 1`.
- **Número fora do formato recusado em vez de arredondado.** O valor do
  serviço (`convalor` ou `nfsvalortotal`) e a alíquota do Simples
  (`nfsaliquota` ou `LWNFSE_ALIQUOTA_SIMPLES`) vão como lidos, sem
  arredondamento. Zeros além da segunda casa não mudam o valor (`3.5000`
  vale 3,50); casa significativa além da segunda (`3.4567`, `1500.123`),
  vírgula (`1500,50`), sinal (`+5`), ponto sem dígito antes ou depois
  (`.50`, `1500.`), expoente (`1e3`) ou outro texto que não seja número
  sem sinal com ponto passam a ser recusados antes do envio, com
  `VALIDACAO_LOCAL` e o campo do contrato. Antes, eram arredondados ou
  convertidos em silêncio.
- **Removida a chave opcional `LWNFSE_EXIGIR_TOMADOR_ENDERECO`.** Quem a
  ligou deixa de ter a recusa local de nota sem tomador identificado com
  endereço; a exigência, quando valer, vem da API e da Sefin. Num banco
  que ainda tenha a chave na `apiDetalhe`, ela é ignorada e pode ser
  apagada. O DDL deixa de criá-la.
- **Removida a chave opcional `LWNFSE_EXIGIR_NBS`.** Quem a ligou deixa de
  ter a recusa local de nota sem código NBS; se o NBS for exigido, a API e
  a Sefin recusam. Num banco que ainda tenha a chave, ela é ignorada e
  pode ser apagada. O DDL deixa de criá-la. O NBS informado continua com
  o formato conferido (9 dígitos).

### Outras mudanças

- **Releases.** A partir desta versão, cada versão tem Release com o
  projeto ScriptCase exportado anexado
  (`lideranota-scriptcase-1.2.0.zip`), *pre-release* enquanto a produção
  da API estiver abaixo da `api-minima`. A 1.2.0 sai como estável: a
  produção já atende à `api-minima`. Use *Watch → Custom → Releases*
  para receber aviso.
- **Mantidas:** a recusa de tomador do exterior (o contrato só aceita
  tomador nacional) e a lista branca `LWNFSE_SERVICOS_PERMITIDOS`, filtro
  do próprio integrador, desligada por padrão.
- **Documentação.** `docs/estrutura-das-aplicacoes.md` descreve a
  validação local que fica (formato e combinações estruturais do
  contrato).
- **Funções auxiliares documentadas.** O README, a estrutura das
  aplicações e o guia de migração dizem que a biblioteca e os botões
  dependem de `exibirMsgConfirmacao`, `lw_lookup` e `lw_select`, que o
  projeto do `.zip` traz e a biblioteca não define.
- **Lookup do intermediário.** O item 7.4 de
  `aplicacoes/botoes-e-aplicacoes.php` deixa de dizer que o lookup é igual
  ao do tomador: só o do intermediário filtra `pesativo = 1`. Só o
  comentário muda.
- **Guia de migração.** `docs/migracao.md` passa a levar à 1.2.0,
  inclusive a partir da versão anterior do kit, sem script de banco novo.
- **Conferências do banco no phpMyAdmin.** As conferências 10.1, 10.3 e
  10.5 de `banco/lwnfse_core.sql` e as da seção 6 de
  `banco/migracao-1.1.0.sql` deixam de usar `DATABASE()` e mostram o banco
  na coluna `banco`, uma linha por banco que tenha a `notafiscal_vw`. No
  phpMyAdmin, a consulta que cita `information_schema` no `FROM` roda
  nesse contexto: as contagens davam 0 com o banco correto e, no DDL, a
  conferência 10.2 seguinte falhava sem achar a view. Tabelas, colunas,
  view e chaves não mudam.
- **Testes.** Regressão byte a byte contra a saída da versão anterior,
  com a lista fechada de diferenças acima; um teste por regra retirada e
  pelo formato que continua recusado; guarda de conteúdo público
  estendida a termos de processo interno, rótulos de regra interna e
  e-mails fora do domínio de exemplo.

## [1.1.0] — pré-lançamento

Exige a API LideraNota `v0.15.0` ou superior (máxima testada: `v0.15.0`).
Versão minor: tudo o que entra é opcional, e um sistema que não usa nada
de novo envia exatamente a mesma requisição da versão anterior.

### Origem

Até aqui o kit levava por nota só parte dos campos da nota do contrato da
API `v0.15.0`: alguns só vinham da `apiDetalhe`, valendo para todas as
notas, e outros (ISSQN de não optante, tributos federais, classificação
IBS/CBS e intermediário) não eram enviados. Quem precisava deles numa nota
emitia por fora do kit.

### Mudanças (API `v0.15.0`)

- **Todos os campos da nota, nota a nota.** Todo campo da nota de
  `POST /v1/lotes`, exceto `idOperacao` (derivado da nota, para a
  reemissão não duplicar), pode vir de uma coluna opcional de nome fixo da
  `notafiscal_vw`: `emitente.*`, `ibsCbs.*` (inclusive os três códigos),
  `valores.totTrib` em qualquer formato, `tribISSQN`, `tpImunidade`,
  `exigSusp`, `tpRetISSQN`, `tribFed.piscofins` e as retenções federais.
  Coluna ausente, `NULL` ou vazia não muda nada; preenchida, prevalece
  sobre a `apiDetalhe` só naquela nota. Os valores vão como estão, sem
  cálculo, conversão nem arredondamento; a validação local se limita ao
  formato e às combinações que o próprio contrato exige. Nenhuma chave
  nova na `apiDetalhe`. Detalhes em `docs/estrutura-das-aplicacoes.md`,
  seção 8.
- **Intermediário.** Nova coluna `nfs_itmpesid` (pessoa do mesmo cadastro
  do tomador) e alias `itm*` na view, com `LEFT JOIN`. Com `tpRetISSQN`
  na nota, `issRetido` deixa de ir, como pede o contrato.
- **DDL.** 31 colunas novas em `notafiscal`, todas `NULL` e sem padrão,
  chave estrangeira e índice do intermediário, view com os alias e a
  conferência 10.5 (colunas opcionais que a view expõe). A view passa a
  não ser gravável (por causa do `LEFT JOIN`): o formulário da nota é da
  tabela, como sempre foi.
- **Formulário da nota.** BLOCO 7 de `aplicacoes/botoes-e-aplicacoes.php`:
  campos novos e lookup do intermediário, sem código novo. Os botões e as
  blanks não mudam.
- **Guia de migração** (`docs/migracao.md`) e script de banco
  (`banco/migracao-1.1.0.sql`), para quem usa a biblioteca anterior ao kit
  ou a versão anterior do kit.
- **Cobertura do contrato.** Cópia dos campos da nota do contrato guardada
  em `tests/fixtures/`, extraída por `tools/campos_do_contrato.php`, e
  teste que falha se algum campo ficar sem fonte. A vigilância semanal
  passa a conferir a cópia quando o contrato publicado chega à mesma
  versão.
- **Testes.** Regressão byte a byte contra a saída da versão anterior com
  as colunas novas ausentes, `NULL` e vazias; teste de conteúdo público
  mais estrito para o nome interno (registro da tabela `api` só na linha
  do DDL; endereço de repositório só no teste dos workflows) e estendido
  ao guia de migração.
- **Workflows.** `actions/checkout` passa da v4 (Node 20, obsoleto) para a
  v7 (Node 24).

## [1.0.0] — pré-lançamento

Primeira versão publicada em repositório próprio, sob licença MIT. Exige a
API LideraNota `v0.15.0` ou superior (máxima testada: `v0.15.0`).

### Origem

Até aqui o kit era distribuído como arquivos avulsos, fora de controle de
versão, e descrevia a API da série `v0.10.x`. As peças estavam em versões
diferentes entre si: a biblioteca se identificava como `2026-11-16.1-core`
e o código dos botões citava `2026-11-03.1`. A partir desta versão todas as
peças citam uma única versão do kit, declarada no `MANIFESTO.md`.

O histórico anterior da biblioteca (versões `2026-11-03.1` a
`2026-11-16.1-core`) trouxe as regras que continuam valendo e estão no
`RESTRICOES-SCRIPTCASE.md`: nenhuma variável com nome de coluna,
`sc_exec_sql` em comando próprio, conexão sem variável, fuso explícito nas
datas do sistema (`LWNFSE_TIMEZONE`) e a coluna `nfslwocorridoem` para
ordenar eventos de webhook.

### Mudanças (API `v0.15.0`)

- **Chave de acesso alfanumérica.** A chave de acesso da NFS-e passa a ser
  tratada como 50 posições alfanuméricas em comentários e documentação. A
  biblioteca já gravava a chave sem truncar nem filtrar letras; agora há
  teste que garante isso.
- **Dados fiscais do prestador na nota.** Novos campos opcionais
  `emitente.regApTribSN`, `emitente.inscricaoMunicipal`,
  `emitente.enviarInscricaoMunicipal`, `valores.totTrib` (`vTotTrib`,
  `pTotTrib` ou `pTotTribSN`, um só formato por nota) e `ibsCbs.enviar`.
  Cada um é ligado por uma chave nova da `apiDetalhe`, que nasce desligada:
  `LWNFSE_ENVIAR_REG_AP_TRIB_SN`, `LWNFSE_ENVIAR_IM`,
  `LWNFSE_INSCRICAO_MUNICIPAL`, `LWNFSE_IBSCBS_ENVIAR`,
  `LWNFSE_TOT_TRIB_FORMATO`, `LWNFSE_P_TOT_TRIB_SN`,
  `LWNFSE_P_TOT_TRIB_FED`, `LWNFSE_P_TOT_TRIB_EST`,
  `LWNFSE_P_TOT_TRIB_MUN` e `LWNFSE_COLUNAS_V_TOT_TRIB`. Com todas
  desligadas, a requisição é idêntica à da versão anterior (teste de
  regressão com a saída da biblioteca antiga). Os valores vão exatamente
  como configurados, sem soma, conversão nem arredondamento. Detalhes em
  `docs/estrutura-das-aplicacoes.md`, seção 6.
- **Fonte dos dados fiscais.** `fonteDadosFiscais` da consulta e do webhook
  é lido de forma defensiva (ausente, `null` ou parcial não quebra) e
  devolvido em `$campos['fonteDadosFiscais']`; nova função
  `lwnfse_fonte_dados_fiscais_da_nota()` para ler da nota gravada.
- **`LWNFSE_REG_AP_TRIB_SN` documentada corretamente:** `0` = não optante
  ou não configurado, `1` = ME/EPP que apura o ISSQN pelo Simples, `2` ou
  `3` = ME/EPP que apura o ISSQN fora do Simples. O comportamento não mudou.
- **Verificador com as colunas do DDL.** O `scriptcase_lint.php` passa a
  rodar com os nomes de coluna extraídos de `banco/lwnfse_core.sql` e achou
  uma variável com nome de coluna (`$apiId`, coluna `apiid`), renomeada.
  As 12 chamadas a `preg_replace()` sem guarda das aplicações de documento
  passaram a usar `lwnfse_preg()`. Os 3 avisos restantes estão justificados
  no `RESTRICOES-SCRIPTCASE.md`.
- **Dados de exemplo do DDL** trocados por dados fictícios.
- **Repositório:** README, manifesto, CI em todo pull request (verificador
  e testes em PHP 8.2), vigilância semanal do contrato publicado e template
  de pull request com os checklists.
