# Estrutura das aplicações ScriptCase

Projeto de referência do kit de integração LideraNota para emissão de
NFS-e Nacional. Kit **1.2.0**.
Banco: `banco/lwnfse_core.sql` · Biblioteca: `biblioteca/lwNFSE_core.php`
(`lwnfse_versao()` = `kit-1.2.0-core`) · Código das aplicações:
`aplicacoes/botoes-e-aplicacoes.php`

> Edição **core**: a biblioteca completa menos o envio de nota por
> e-mail. Seis entradas públicas, sem integração com provedor de e-mail
> e sem envio automático na autorização.

---

## Fluxo

```
  servicoForm ──┐
                ├──► geradorNotasControl ──► notafiscal ('Gerada')
  pessoaGrid  ──┘                                  │
                                                   ▼
                                      notafiscalGrid  [Emitir selecionadas]
                                                   │  emitirNotaFiscalNacional()
                                                   ▼
                                       API LideraNota  (202 = só recebeu)
                                                   │
                        ┌──────────────────────────┴───────────────────┐
                        ▼                                              ▼
            lwnfse_webhook_blank                        notafiscalGrid [Sincronizar]
            (caminho normal)                            (quando o webhook falha)
                        │                                              │
                        └──────────────┬───────────────────────────────┘
                                       ▼
                              notafiscal ('Autorizado')
                                       │
                        ┌──────────────┴──────────────┐
                        ▼                             ▼
             lwnfse_danfe_pdf_blank          lwnfse_xml_blank
```

A emissão é **assíncrona**: o `202` confirma só a recepção. A autorização
chega depois, por webhook ou por sincronização. Nenhuma tela deve esperar
a autorização no mesmo clique.

---

## 1. Cadastros

### `empresaForm` — Form (edição única)
Tabela `empresa`. O prestador.

O CNPJ **não vai no payload** — a API o deduz do token. Ele fica aqui
para a tela e para o caso de multiempresa.

Campos: nome, fantasia, CNPJ, inscrição municipal, endereço, código IBGE
do município, e-mail de contato, telefone.

> O CNPJ é `VARCHAR`, não numérico: desde julho/2026 pode ter letras nas
> 12 primeiras posições (IN RFB 2229/2024).

### `pessoaGrid` + `pessoaForm` — Grid com Form de edição
Tabela `pessoa`. Clientes (tomadores), com endereço, telefone e e-mail na
própria linha.

Campos obrigatórios para emitir: `pesnome`, `pescpfcnpj`.
O endereço vai completo ou não vai: `peslogradouro`, `pesnumero`,
`pesbairro`, `pescep`, `pescodigomunicipio` (o objeto `endereco` da API
exige os cinco). Quando a nota exige endereço (tomador com CNPJ, ISS
retido), quem decide é a API LideraNota, com a Sefin.

`pespais` controla o tratamento de tomador no exterior. Deixe `Brasil`.

> Valide CPF/CNPJ no form. A biblioteca só confere o formato (11 dígitos,
> ou 14 caracteres com os 2 últimos numéricos); o dígito verificador fica
> com a API e a Sefin, e o erro na tela na hora do cadastro custa menos que
> uma nota recusada.

### `servicoGrid` + `servicoForm` — Grid com Form
Tabela `servico`. Catálogo com os três códigos fiscais.

| Campo | O que é |
|---|---|
| `srvctncodigo` | tributação nacional, 6 dígitos, tabela da Sefin |
| `srvctmcodigo` | tributação municipal, até 3 dígitos, varia por município; vazio = campo omitido na nota |
| `srvnbscodigo` | NBS, 9 dígitos |
| `srvvalor` | valor sugerido, copiado para a nota |
| `srvaliquota` | alíquota efetiva do Simples, em percentual (`3.5` = 3,5%); só vai com ISS retido e `LWNFSE_REG_AP_TRIB_SN = 1` |

---

## 2. Notas

### `geradorNotasControl` — Control
Cria notas em lote. É o ponto de partida da emissão mensal.

Entradas: competência, serviço, empresa, seleção de clientes (ou todos os
ativos). Saída: um `INSERT ... SELECT` em `notafiscal` com status `Gerada`.

Os códigos fiscais são **copiados** do serviço para a nota. Documento
fiscal não pode mudar porque o catálogo mudou depois.

### `notafiscalGrid` — Grid com seleção múltipla
SQL sobre `notafiscal_vw`. É a tela principal.

**Filtros:** competência, status, cliente.
**Colunas:** nfsid, competência, cliente, valor, status, nº da NFS-e, mensagem da API.

**Botões de execução (Run), sobre as linhas marcadas:**

```php
// Emitir selecionadas
$ids = implode(',', [gCH]);
$cfg = lwnfse_carregar_config();
lwnfse_debug(true);   // passo a passo na tela; comente em produção
$r = emitirNotaFiscalNacional($ids, $cfg);
exibirMsgConfirmacao($r['enviadas'] . ' nota(s) enviada(s). '
    . 'A autorização chega por webhook.', 4000);
```

```php
// Sincronizar selecionadas
$ids = implode(',', [gCH]);
$cfg = lwnfse_carregar_config();
$r = sincronizarNotaFiscalNacional($ids, $cfg);
exibirMsgConfirmacao($r['atualizadas'] . ' nota(s) atualizada(s).', 4000);
```

**Botões de linha:** abrir o form, ver DANFSe, baixar XML.

> A sincronização não é opcional. O contrato a exige como alternativa
> quando o webhook está fora do ar, e notas em `pendente_intervencao`
> **não geram webhook nenhum** — só se resolvem consultando.

### `notafiscalForm` — Form
Edição de uma nota e as três ações individuais.

| Botão | Chama | Observação |
|---|---|---|
| Registrar nota | `emitirNotaFiscalNacional` | bloqueada se já enviada |
| Consultar | `sincronizarNotaFiscalNacional` | grava o status |
| Cancelar | `cancelarNotaFiscalNacional` | motivo de 15 a 255 caracteres |

Os três códigos estão em `aplicacoes/botoes-e-aplicacoes.php`, blocos 1 a 3.

Campos do segundo grupo (`nfslw*`, `nfsapi*`) ficam **somente leitura**:
são escrita da biblioteca.

O formulário é da tabela `notafiscal`, não da view. Os campos da nota por
coluna (seção 8) e o lookup do intermediário (`nfs_itmpesid`) entram nele
como campos opcionais: ver o BLOCO 7 de `aplicacoes/botoes-e-aplicacoes.php`.

O cancelamento precisa de dois campos na tela — motivo com opções fixas e
justificativa em texto livre — concatenados num só, porque a API tem um
campo só e "Outros" sozinho tem 6 caracteres e seria recusado.

### Validação local antes do envio

A biblioteca recusa antes do envio (`VALIDACAO_LOCAL`, com o campo da
API) só o que o contrato da API não aceita por formato ou estrutura:

- competência fora do formato, descrição vazia, código de tributação
  nacional sem 6 dígitos, NBS e município de prestação fora do formato;
- código de tributação municipal com mais de 3 dígitos. Vazio é omitido
  da nota; informado, completa zeros à esquerda e vai como está,
  inclusive `000`;
- tomador com CPF/CNPJ fora do formato (11 dígitos, ou 14 caracteres com
  os 2 últimos numéricos), sem conferir dígito verificador; tomador sem
  nome; endereço incompleto (vai completo ou não vai);
- valor do serviço (`convalor` ou `nfsvalortotal`) e alíquota do Simples
  (`nfsaliquota` ou `LWNFSE_ALIQUOTA_SIMPLES`) fora do formato do
  contrato: número sem sinal, com ponto, até 15 dígitos antes do ponto no
  valor e 1 na alíquota, e no máximo 2 casas significativas. Zeros além
  da segunda casa não mudam o valor (`3.5000` vale 3,50), mas o kit
  **não arredonda nem converte**: `3.4567`, `1500.123` ou `1500,50` são
  recusados, para o operador corrigir na nota;
- percentual do `totTrib` da `apiDetalhe` (`LWNFSE_P_TOT_TRIB_*`) fora do
  formato: até 3 dígitos antes do ponto e até 2 casas, sem teto de 100;
- as combinações da seção 8.3.

Valor mínimo, faixa da alíquota do Simples, alíquota exigida com ISS
retido, tomador e endereço exigidos pela retenção ou pelo CNPJ, NBS
exigido, teto do percentual e dígito verificador do documento ficam com a
API e a Sefin: a nota segue, e a
recusa, se houver, volta pelo caminho de erro de sempre. A condição de
envio da alíquota do Simples não muda: só com ISS retido e
`LWNFSE_REG_AP_TRIB_SN = 1`; sem alíquota informada, a nota vai sem ela.

---

## 3. Documentos (Blank)

| Aplicação | Entrada | Entrega |
|---|---|---|
| `lwnfse_danfe_pdf_blank` | `gNFSID_LWNFSEB` | página com visualizador + botão Baixar |
| `lwnfse_xml_blank` | `gNFSID_LWNFSEB` | XML como download |

Chamada a partir da grid ou do form:

```php
sc_redir(lwnfse_danfe_pdf_blank, gNFSID_LWNFSEB = {nfsid}, '_blank');
```

Em **Propriedades**, desligue cabeçalho e rodapé: qualquer HTML do
template vira lixo no começo do arquivo binário.

Declare `gNFSID_LWNFSEB` como global de **Entrada**.

O XML sai como a Sefin assinou. Não reindente, não reencode, não
reserialize: qualquer um dos três invalida a assinatura.

---

## 4. Webhook

### `lwnfse_webhook_blank` — Blank
Recebe os eventos da API. Código no bloco 6.

**Em Propriedades > Segurança, "Usa segurança": NÃO.**

É o passo que mais quebra em silêncio: com a segurança ligada o
ScriptCase devolve a tela de login, que é `200` — e qualquer `2xx`
encerra a entrega. O evento se perde sem deixar sinal.

Cabeçalho e rodapé desligados.

URL do webhook: HTTPS, certificado de autoridade pública, sem
usuário:senha embutidos e **final** — redirect de `http` para `https`, de
barra final ou de domínio conta como falha e não é seguido.

| Situação | Resposta |
|---|---|
| token ausente ou diferente | 401 |
| sem configuração | 500 |
| corpo inválido | 400 |
| nota não localizada | 500 (pode ser corrida) |
| aplicado, ou repetir não resolve | 200 |

---

## 5. Configuração e consulta

### `apiDetalheGrid` — Grid editável
Tabela `apiDetalhe`, filtrada por `apd_apiid`. Os parâmetros da API.

> Esconda o valor dos parâmetros de token na grid, ou restrinja a
> aplicação ao administrador. Token em tela é token vazado.

### `notasDoMesGrid` — Grid ou Report
Notas autorizadas no período, com número, chave, valor e cliente.
Serve de conferência contra a contabilidade.

### `lwnfseEventoGrid` — Grid (opcional)
Tabela `lwnfse_evento`. Histórico de webhooks recebidos: quando chegou,
de que tipo, que nota, qual o desfecho. Responde "esse evento chegou?"
sem depender de consulta ao suporte.

---

## 6. Dados fiscais do prestador na nota pela apiDetalhe

Desde a versão `v0.15.0` da API, a nota pode levar dados fiscais do
prestador que prevalecem sobre o cadastro dele na LideraNota, só para
aquela nota. No kit, cada campo é ligado por uma chave da `apiDetalhe`
que **nasce desligada**: com todas desligadas, a requisição é
exatamente a mesma das versões anteriores do kit, e nada muda numa
instalação existente.

| Chave | Valores | Campo enviado |
|---|---|---|
| `LWNFSE_ENVIAR_REG_AP_TRIB_SN` | `0` (desligada) ou `1` | `emitente.regApTribSN`, com o valor de `LWNFSE_REG_AP_TRIB_SN` (`1`, `2` ou `3`; só prestador ME/EPP) |
| `LWNFSE_ENVIAR_IM` | vazio (desligada), `sim` ou `nao` | `emitente.enviarInscricaoMunicipal` `true` ou `false`; com `sim` e `LWNFSE_INSCRICAO_MUNICIPAL` preenchida, também `emitente.inscricaoMunicipal` |
| `LWNFSE_INSCRICAO_MUNICIPAL` | 1 a 15 caracteres, enviados como estão | `emitente.inscricaoMunicipal` (só com `LWNFSE_ENVIAR_IM = sim`) |
| `LWNFSE_IBSCBS_ENVIAR` | vazio (desligada), `sim` ou `nao` | `ibsCbs.enviar` `true` ou `false` |
| `LWNFSE_TOT_TRIB_FORMATO` | vazio ou `0` (desligada), `pTotTribSN`, `pTotTrib` ou `vTotTrib` | `valores.totTrib`, sempre num **só** formato |
| `LWNFSE_P_TOT_TRIB_SN` | percentual, ex.: `6.00` | `valores.totTrib.pTotTribSN` (formato `pTotTribSN`) |
| `LWNFSE_P_TOT_TRIB_FED`, `_EST`, `_MUN` | percentuais, ex.: `13.45` | `valores.totTrib.pTotTrib` (formato `pTotTrib`) |
| `LWNFSE_COLUNAS_V_TOT_TRIB` | três colunas da nota, `federal,estadual,municipal` | `valores.totTrib.vTotTrib`, em reais, lidos da nota (formato `vTotTrib`) |

Regras:

- `LWNFSE_REG_AP_TRIB_SN`: `0` = não optante do Simples (ou não configurado),
  `1` = ME/EPP que apura o ISSQN pelo Simples, `2` ou `3` = ME/EPP que apura
  o ISSQN fora do Simples. A mesma chave continua decidindo o envio de
  `valores.aliquotaSimples` com ISS retido, como antes.
- Os valores vão **exatamente como configurados**: a biblioteca não soma,
  não completa, não converte e não arredonda. Percentual e valor usam ponto
  e até 2 casas, sem zero à esquerda (`6.00`, `13.45`, `0`). Fora disso, a
  nota é recusada antes do envio, com o nome do campo da API.
- `LWNFSE_ENVIAR_IM = nao` nunca envia a IM junto: a API recusa essa
  combinação.
- O formato `vTotTrib` muda a cada nota, por isso vem de colunas da nota (a
  view `notafiscal_vw` precisa expô-las). Coluna ausente ou vazia recusa a
  nota antes do envio.
- `0` e vazio desligam a chave. Para enviar `false`, use `nao`.
- Cada um desses campos também pode vir de uma coluna da própria nota, que
  prevalece sobre a chave só naquela nota (seção 8).

**Fonte dos dados fiscais.** A consulta e o webhook trazem
`fonteDadosFiscais`, que diz, campo a campo, se o dado da nota autorizada
veio da nota (`nota`) ou do cadastro (`cadastro`). A biblioteca o lê sem
quebrar com nota anterior que não tem o campo e o devolve em
`$campos['fonteDadosFiscais']` (por exemplo
`'emitente.regApTribSN' => 'cadastro'`). Para ler de uma nota já gravada,
sem ir à API, use `lwnfse_fonte_dados_fiscais_da_nota($nota)`. O dado não
vai para coluna nova: fica no `nfsapijson`, como o resto da resposta.

**Chave de acesso.** A chave de acesso da NFS-e tem 50 posições
**alfanuméricas** (pode ter letras). `nfschave VARCHAR(60)` já comporta;
não a trate como só dígitos.

---

## 7. Menu

```
Cadastros   Empresa · Clientes · Serviços
Notas       Gerar notas · Notas fiscais · Notas do mês
Sistema     Configurações da API · Eventos de webhook
```

As três blanks de documento e a de webhook **não entram no menu**: são
chamadas por URL ou por botão.

---

## 8. Campos da nota por coluna

Todo campo da nota do contrato da API (`POST /v1/lotes`) pode ser informado
nota a nota, por uma coluna **opcional** de nome fixo da `notafiscal_vw`.
A única exceção é `idOperacao`, que continua derivado de `nfsid`
(`lwnfse_id_operacao()`), porque a reemissão sem duplicar depende dele.

Regra geral:

- **Coluna vazia = como antes.** Coluna ausente na view, `NULL` ou vazia
  não muda nada: vale a chave da `apiDetalhe` onde ela existe (seção 6);
  onde não existe, o campo não vai. Uma view que não expõe nenhuma dessas
  colunas continua funcionando sem alteração.
- **Coluna preenchida prevalece** sobre a `apiDetalhe` só naquela nota,
  campo a campo.
- **Valor explícito desliga.** Nos campos de liga e desliga, o valor que
  desliga (tabela abaixo) vence a chave ligada da `apiDetalhe`.
- **Valores como estão.** A biblioteca não calcula, não soma, não converte
  e não arredonda: decimal vai como o texto lido (`1500.00`, `0.00`),
  enumeração vai como número só depois de conferida (`2a` é recusado),
  código vai exatamente como gravado (sem tirar pontuação nem completar
  zeros). Fora do formato, a nota é recusada antes do envio
  (`VALIDACAO_LOCAL`), com o caminho do campo da API.
- **Nunca gravadas pela biblioteca.** Nenhuma dessas colunas é escrita
  pelo kit, nem com o que a API devolver: `lwnfse_gravar_resultado()`
  grava só as colunas do contrato de escrita do DDL. `fonteDadosFiscais`
  continua só informativo (seção 6).
- **O kit não confere o perfil do prestador.** A coluna "perfil" diz a
  quem o campo se aplica; quem confere é a API.

Formatos: *decimal* é número sem sinal, com ponto, até 2 casas e sem zero à
esquerda (`0`, `6.5`, `1500.00`), com o limite de dígitos inteiros
indicado; *sim/nao* é `sim` ou `nao`, em minúsculas e sem acento (`0` e
`1` são recusados de propósito: formulário que grava `0` em campo vazio
não pode desligar nada em silêncio).

### 8.1 Colunas da tabela `notafiscal`

| Coluna | Campo da API | Tipo no DDL | Formato | Valor que desliga | Perfil do prestador |
|---|---|---|---|---|---|
| `nfsregaptribsn` | `emitente.regApTribSN` | `TINYINT` | `1`, `2` ou `3` | `0` | ME/EPP |
| `nfsenviarim` | `emitente.enviarInscricaoMunicipal` | `VARCHAR(3)` | sim/nao | `nao` (envia `false`) | todos |
| `nfsemitim` | `emitente.inscricaoMunicipal` | `VARCHAR(20)` | 1 a 15 caracteres, como estão | — | todos |
| `nfsibscbsenviar` | `ibsCbs.enviar` | `VARCHAR(3)` | sim/nao | `nao` (envia `false`) | todos; `false` é recusado pela API para não optante |
| `nfsibscbscindop` | `ibsCbs.codigoIndicadorOperacao` | `VARCHAR(6)` | 6 dígitos | — | todos |
| `nfsibscbscst` | `ibsCbs.codigoSituacaoTributaria` | `VARCHAR(3)` | 3 dígitos | — | todos |
| `nfsibscbscclasstrib` | `ibsCbs.codigoClassificacaoTributaria` | `VARCHAR(6)` | 6 dígitos | — | todos |
| `nfstottribformato` | formato de `valores.totTrib` | `VARCHAR(10)` | `pTotTribSN`, `pTotTrib`, `vTotTrib` ou `nenhum` | `nenhum` | não optante e ME/EPP |
| `nfsptottribsn` | `valores.totTrib.pTotTribSN` | `DECIMAL(5,2)` | decimal, até 3 dígitos inteiros | — | ME/EPP |
| `nfsptottribfed` | `valores.totTrib.pTotTrib.pTotTribFed` | `DECIMAL(5,2)` | decimal, até 3 dígitos inteiros | — | não optante e ME/EPP |
| `nfsptottribest` | `valores.totTrib.pTotTrib.pTotTribEst` | `DECIMAL(5,2)` | decimal, até 3 dígitos inteiros | — | não optante e ME/EPP |
| `nfsptottribmun` | `valores.totTrib.pTotTrib.pTotTribMun` | `DECIMAL(5,2)` | decimal, até 3 dígitos inteiros | — | não optante e ME/EPP |
| `nfsvtottribfed` | `valores.totTrib.vTotTrib.vTotTribFed` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfsvtottribest` | `valores.totTrib.vTotTrib.vTotTribEst` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfsvtottribmun` | `valores.totTrib.vTotTrib.vTotTribMun` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfstribissqn` | `valores.tribISSQN` | `TINYINT` | `1`, `2` ou `4` | — | não optante |
| `nfstpimunidade` | `valores.tpImunidade` | `TINYINT` | `1` a `5` | — | não optante |
| `nfstpsusp` | `valores.exigSusp.tpSusp` | `TINYINT` | `1` ou `2` | — | não optante |
| `nfsnprocesso` | `valores.exigSusp.nProcesso` | `VARCHAR(30)` | 30 dígitos | — | não optante |
| `nfstpretissqn` | `valores.tpRetISSQN` | `TINYINT` | `1`, `2` ou `3` | — | não optante |
| `nfspiscofinscst` | `valores.tribFed.piscofins.CST` | `VARCHAR(2)` | CST do PIS/COFINS, 2 dígitos | — | não optante e ME/EPP |
| `nfsvbcpiscofins` | `valores.tribFed.piscofins.vBCPisCofins` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfspaliqpis` | `valores.tribFed.piscofins.pAliqPis` | `DECIMAL(4,2)` | decimal, até 2 dígitos inteiros | — | não optante e ME/EPP |
| `nfspaliqcofins` | `valores.tribFed.piscofins.pAliqCofins` | `DECIMAL(4,2)` | decimal, até 2 dígitos inteiros | — | não optante e ME/EPP |
| `nfsvpis` | `valores.tribFed.piscofins.vPis` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfsvcofins` | `valores.tribFed.piscofins.vCofins` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfstpretpiscofins` | `valores.tribFed.piscofins.tpRetPisCofins` | `TINYINT` | `0` a `9` | — | não optante e ME/EPP |
| `nfsvretcp` | `valores.tribFed.vRetCP` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfsvretirrf` | `valores.tribFed.vRetIRRF` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfsvretcsll` | `valores.tribFed.vRetCSLL` | `DECIMAL(15,2)` | decimal, em reais | — | não optante e ME/EPP |
| `nfs_itmpesid` | intermediário (pessoa) | `INT`, chave estrangeira `fk_nfs_itm` para `pessoa`, índice `idx_nfs_itm` | `pesid` de uma pessoa | vazio = sem intermediário | não optante |

Todas são `NULL` e sem valor padrão. Num sistema existente, uma view pode
expor `VARCHAR` no lugar de `DECIMAL`, desde que no formato decimal acima.

### 8.2 Alias do intermediário na view

O intermediário é uma pessoa do mesmo cadastro do tomador, ligada à nota
por `nfs_itmpesid` e exposta pela view com `LEFT JOIN pessoa i` (uma linha
por nota, com ou sem intermediário):

| Alias | Coluna de `pessoa` | Campo da API |
|---|---|---|
| `itmid` | `pesid` | presença do intermediário |
| `itmnome` | `pesnome` | `intermediario.nome` |
| `itmcpfcnpj` | `pescpfcnpj` | `intermediario.documento` |
| `itmemail` | `pesemail` | `intermediario.email` |
| `itmtelefone` | `pestelefone` | `intermediario.telefone` |
| `itmcep` | `pescep` | `intermediario.endereco.cep` |
| `itmlogradouro` | `peslogradouro` | `intermediario.endereco.logradouro` |
| `itmnumero` | `pesnumero` | `intermediario.endereco.numero` |
| `itmcomplemento` | `pescomplemento` | `intermediario.endereco.complemento` |
| `itmbairro` | `pesbairro` | `intermediario.endereco.bairro` |
| `itmcodigomunicipio` | `pescodigomunicipio` | `intermediario.endereco.codigoMunicipio` |

- O intermediário existe quando `itmid` vem preenchido. View sem esses
  alias = sem intermediário = nada muda.
- As normalizações são as do tomador: pontuação do documento, DDI do
  telefone, texto Latin-1 no endereço; e-mail e telefone fora do formato
  não vão.
- O kit confere só o formato: documento com 11 dígitos (CPF) ou 14
  caracteres com os 2 últimos numéricos (CNPJ, inclusive alfanumérico),
  **sem** dígito verificador; nome preenchido; endereço completo ou
  nenhum (CEP, logradouro, número, bairro e município, porque o objeto
  `endereco` da API exige os cinco).
- O kit **não** exige endereço do intermediário por ele ter CNPJ, não exige
  intermediário com `tpRetISSQN = 3`, não compara a raiz do CNPJ com a do
  prestador e não confere o país: isso fica com a API.

### 8.3 Precedências e combinações

| Campo | Regra |
|---|---|
| `emitente.regApTribSN` | `nfsregaptribsn` em `1`, `2` ou `3` vai na nota mesmo com `LWNFSE_ENVIAR_REG_AP_TRIB_SN` desligada; `0` desliga na nota, sem erro de configuração; vazia = seção 6. A coluna **não** muda a decisão da `aliquotaSimples`, que continua por `LWNFSE_REG_AP_TRIB_SN` |
| `emitente.enviarInscricaoMunicipal` e `inscricaoMunicipal` | Envio = `nfsenviarim`; senão `true` se `nfsemitim` estiver preenchida; senão `LWNFSE_ENVIAR_IM`. IM, só com envio `true` = `nfsemitim`; senão `LWNFSE_INSCRICAO_MUNICIPAL`. `nfsenviarim = nao` com `nfsemitim` preenchida recusa a nota; com `nao`, a IM da `apiDetalhe` não vai |
| `valores.totTrib` | `nfstottribformato` preenchida decide o formato **e todos os valores vêm só das colunas da nota**: `pTotTribSN` de `nfsptottribsn`; `pTotTrib` das três `nfsptottrib*`; `vTotTrib` das três `nfsvtottrib*`. Coluna exigida vazia recusa a nota. `nenhum` omite o `totTrib` mesmo com `LWNFSE_TOT_TRIB_FORMATO` ligada. Vazia = seção 6, inclusive o `vTotTrib` pelas colunas de `LWNFSE_COLUNAS_V_TOT_TRIB`. O formato nunca é deduzido das colunas preenchidas |
| `valores.tpRetISSQN` e `issRetido` | Com `nfstpretissqn` preenchida, a nota **não leva** `issRetido`. Nota com ISS retido (a coluna de `LWNFSE_COLUNA_RETENCAO`, padrão `nfsiss_retido`) e `tpRetISSQN` diferente de `2` é recusada. `tpRetISSQN` não passa a exigir endereço do tomador nem intermediário |
| `ibsCbs` | Envio = `nfsibscbsenviar`; senão `LWNFSE_IBSCBS_ENVIAR`. Os três códigos vêm só da nota. O objeto vai com o envio (se houver) e os códigos preenchidos; vazio, não vai |

Combinações que o kit recusa antes do envio, porque o contrato da API não
as aceita: `exigSusp` sem `tpSusp` e `nProcesso` juntos; ISS retido com
`tpRetISSQN` diferente de `2`; endereço do intermediário incompleto;
`totTrib` com formato fora da lista ou com esfera faltando; campo do
`piscofins` sem o `CST`; CST do IBS/CBS sem `cClassTrib` (ou o contrário);
`ibsCbs.enviar = false` com algum código; `enviarInscricaoMunicipal =
false` com a inscrição. Todo o resto (perfil do prestador, imunidade,
suspensão ou retenção incoerentes com outro campo, comparações com o valor
do serviço, tabelas oficiais) fica com a API.

### 8.4 Como ligar o `vTotTrib` por nota

Preencha `nfstottribformato = vTotTrib` e as três colunas `nfsvtottribfed`,
`nfsvtottribest` e `nfsvtottribmun`. Quem já guarda esses valores em
colunas próprias as expõe na view com alias (`AS nfsvtottribfed` etc.).
`LWNFSE_COLUNAS_V_TOT_TRIB` continua valendo só quando o formato vem da
`apiDetalhe` (seção 6).

### 8.5 Num sistema existente

A `notafiscal_vw` de um sistema que já existe expõe só as colunas que ele
quiser usar: as que faltarem são simplesmente não informadas. Depois de
acrescentar colunas à tabela, recrie a view (`CREATE OR REPLACE VIEW`),
mesmo que ela use `nf.*`: o MySQL fixa a lista de colunas quando a view é
criada, e a coluna nova só aparece nela depois de recriada. A
conferência 10.5 do DDL lista quais a view expõe. Para o intermediário, a
view precisa do `LEFT JOIN` com a tabela de pessoas e dos 11 alias `itm*`.
Para atualizar um banco, use `banco/migracao-1.1.0.sql` e o guia
[`docs/migracao.md`](migracao.md).

---

## Funções auxiliares do projeto

A biblioteca e o código das aplicações chamam funções que
`biblioteca/lwNFSE_core.php` **não define**. O projeto do `.zip` da
Release já as traz, numa biblioteca auxiliar (`lwFuncoesEspeciais.php`).
Quem anexa só a `lwNFSE_core.php` a um projeto próprio precisa ter as três
no projeto, ao alcance de cada aplicação que usa a biblioteca ou os
trechos; sem elas, a chamada para com `Call to undefined function`.

| Função | Quem chama | O que faz |
|---|---|---|
| `exibirMsgConfirmacao($msg, $tempoMS = 0)` | Botões do `notafiscalForm` (blocos 1 a 3) e da `notafiscalGrid` | Mostra a mensagem ao operador. Com `$tempoMS` maior que 0 (os trechos usam `4000`), a tela volta sozinha depois desse tempo; com 0 ou sem o argumento, espera o operador. Não escapa HTML: o texto que vem da API tem de passar antes por `htmlspecialchars`, como nos blocos 1 a 3 |
| `lw_lookup($sql)` | A biblioteca, em toda leitura do banco (`lwnfse_db_consultar`), e os blocos 4 a 6 | Executa o `SELECT` na conexão da aplicação e devolve uma lista de linhas a partir do índice 0, cada uma um array **associativo** pelo nome da coluna (`$linha[0]['nfsid']`). Sem linhas, devolve array vazio |
| `lw_select($pdo)` | Só a `lw_lookup` do projeto do `.zip`; a biblioteca e os trechos não a chamam direto | Percorre o resultado da consulta e monta a lista de linhas associativas que a `lw_lookup` devolve |

Uma próxima versão do kit deve passar a fornecer essas funções; até lá,
elas são do projeto.

---

## Ordem de implantação

1. Rodar `banco/lwnfse_core.sql` (num banco novo; num banco existente, veja "Atualização" no README)
2. Importar o projeto no ScriptCase (o `.zip` da Release) e anexar `biblioteca/lwNFSE_core.php` como biblioteca do projeto; num projeto próprio, confira antes as "Funções auxiliares do projeto"
3. Preencher `empresa` e os parâmetros em `apiDetalhe` — comece em `homologacao`
4. Gerar a `lwnfse_webhook_blank` e publicá-la; a URL e o token do webhook são combinados com o suporte LideraNota na contratação
5. Cadastrar um cliente e um serviço, gerar uma nota e emitir
6. Conferir que o webhook chegou (`lwnfse_evento` ou `nfslwstatus`)
7. Baixar DANFSe e XML
8. Só então trocar `LWNFSE_AMBIENTE` para `producao` e os tokens

> Regenere **todas** as aplicações sempre que trocar a biblioteca. O ScriptCase
> congela um snapshot dela em cada aplicação gerada; sem regenerar, a
> aplicação continua rodando a cópia antiga. `lwnfse_versao()` diz qual
> está no ar.

---

## Três armadilhas do transpilador

Valem para qualquer código que você acrescentar.

**1. `sc_exec_sql` é macro, não função.** O ScriptCase a troca por um
bloco de comandos antes de compilar. Então: comando próprio, nunca em
ternário ou atribuição; um argumento, em variável simples; sem vírgula
dentro dos parênteses. Monte a SQL numa variável antes.

**2. Variável não pode ter nome de campo.** `$nfsid` vira `$this->nfsid`
— e a reescrita é parcial, sobrando `Undefined variable` em produção.
Use outro nome.

**3. `?>` dentro de comentário `//` encerra o modo PHP.** O resto do
arquivo sai como texto.
