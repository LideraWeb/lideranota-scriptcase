# Estrutura das aplicações ScriptCase

Projeto de referência do kit de integração LideraNota para emissão de
NFS-e Nacional. Kit **1.0.0**.
Banco: `banco/lwnfse_core.sql` · Biblioteca: `biblioteca/lwNFSE_core.php`
(`lwnfse_versao()` = `kit-1.0.0-core`) · Código das aplicações:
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
Obrigatórios quando a nota exige endereço: `peslogradouro`, `pesnumero`,
`pesbairro`, `pescep`, `pescodigomunicipio`.

`pespais` controla o tratamento de tomador no exterior. Deixe `Brasil`.

> Valide CPF/CNPJ no form. A biblioteca também valida, mas o erro na tela
> na hora do cadastro custa menos que uma nota recusada.

### `servicoGrid` + `servicoForm` — Grid com Form
Tabela `servico`. Catálogo com os três códigos fiscais.

| Campo | O que é |
|---|---|
| `srvctncodigo` | tributação nacional, 6 dígitos, tabela da Sefin |
| `srvctmcodigo` | tributação municipal, 3 dígitos, varia por município |
| `srvnbscodigo` | NBS, 9 dígitos |
| `srvvalor` | valor sugerido, copiado para a nota |
| `srvaliquota` | alíquota do Simples (1,8 a 5), só com ISS retido |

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

O cancelamento precisa de dois campos na tela — motivo com opções fixas e
justificativa em texto livre — concatenados num só, porque a API tem um
campo só e "Outros" sozinho tem 6 caracteres e seria recusado.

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

## 6. Dados fiscais do prestador na nota (kit 1.0.0)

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

## Ordem de implantação

1. Rodar `banco/lwnfse_core.sql` (num banco novo; num banco existente, veja "Atualização" no README)
2. Importar o projeto no ScriptCase (o `.zip` da Release) e anexar `biblioteca/lwNFSE_core.php` como biblioteca do projeto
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
