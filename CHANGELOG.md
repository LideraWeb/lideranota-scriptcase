# Changelog

Todas as mudanças relevantes do kit ficam registradas aqui, da mais nova
para a mais antiga. Cada entrada diz a versão da API que motivou a mudança.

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
