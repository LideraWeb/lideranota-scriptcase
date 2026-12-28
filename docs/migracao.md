# Guia de migração para o kit 1.2.0

Leva uma instalação existente do kit de integração LideraNota à versão
**1.2.0**, passo a passo. Vale para três origens:

| Origem | Como reconhecer | O que muda |
|---|---|---|
| **A** — biblioteca anterior ao kit | `lwnfse_versao()` devolve uma data, de `2026-11-03.1` a `2026-11-16.1-core` | Tudo o que a 1.0.0 trouxe (chaves dos dados fiscais na `apiDetalhe`, correções nos blocos 4 e 5) mais o que a 1.1.0 e a 1.2.0 trazem |
| **B** — kit 1.0.0 | `lwnfse_versao()` devolve `kit-1.0.0-core` | O que a 1.1.0 e a 1.2.0 trazem |
| **C** — kit 1.1.0 | `lwnfse_versao()` devolve `kit-1.1.0-core` | Só o que a 1.2.0 traz |

As origens A e B vão direto para a 1.2.0, sem passar pelas versões
intermediárias. Onde os passos diferem, o guia separa A, B e C.

O que a 1.2.0 traz: nenhuma coluna, view ou chave nova. O kit deixa de
recusar antes do envio o que a API e a Sefin decidem e deixa de arredondar
o valor do serviço e a alíquota do Simples. A lista do que muda no envio
está na seção "Mudança de comportamento" da entrada 1.2.0 do
`CHANGELOG.md`.

O que a 1.1.0 traz (origens A e B), em uma frase: todo campo da nota da
API pode ser informado nota a nota, por colunas opcionais da
`notafiscal_vw`, inclusive o intermediário
(`docs/estrutura-das-aplicacoes.md`, seção 8). **Na 1.1.0, enquanto as
colunas novas estiverem vazias, cada nota sai exatamente como antes.**

---

## 1. Antes de começar

1. **Faça uma cópia do banco** com a ferramenta de backup que você já usa,
   e guarde-a até terminar a seção 8.
2. **Exporte o projeto ScriptCase** (o projeto inteiro, com a biblioteca e
   as aplicações). É com essa exportação que se volta atrás (seção 9).
3. **Descubra a origem.** Num botão PHP de qualquer aplicação gerada,
   mostre o retorno de `lwnfse_versao()` (por exemplo, com
   `exibirMsgConfirmacao(lwnfse_versao());`). Compare com a tabela acima.
   Se aparecerem valores diferentes em aplicações diferentes, alguma
   aplicação não foi regenerada da última vez: anote quais.
4. **Confira a API.** A 1.2.0 exige a API LideraNota `v0.15.0` ou
   superior, a mesma da 1.0.0 e da 1.1.0. Os ambientes de homologação e
   de produção já atendem a essa exigência.
5. **Confira números com mais de duas casas** (qualquer origem). A 1.2.0
   recusa antes do envio a alíquota do Simples com casa significativa
   além da segunda, que a versão anterior arredondava em silêncio
   (`3.5000` vale 3,50 e passa; `3.4567` é recusada). Com o DDL do kit, a
   `nfsaliquota` aceita quatro casas; liste as notas afetadas:

   ```sql
   SELECT nfsid, nfsaliquota FROM notafiscal WHERE nfsaliquota <> ROUND(nfsaliquota, 2);
   ```

   Confira também o valor de `LWNFSE_ALIQUOTA_SIMPLES` na `apiDetalhe`.
   O valor do serviço só precisa da mesma conferência se a coluna for sua
   e aceitar mais de duas casas: a `nfsvalortotal` do DDL é
   `DECIMAL(15,2)`. Nota listada é recusada pela 1.2.0, com o campo, até
   o número ter no máximo duas casas significativas.
6. Faça a migração primeiro numa cópia do sistema, em homologação.

---

## 2. Banco de dados

**Origem C: pule esta seção.** A 1.2.0 não muda coluna, view nem chave, e
o banco da 1.1.0 já é o dela. A remoção opcional das duas chaves que a
1.2.0 deixou de ler (fim do item 2.4) vale para qualquer origem e pode
ser feita depois.

Nas origens A e B, o script continua sendo `banco/migracao-1.1.0.sql`,
que também é o esquema da 1.2.0. Ele faz tudo desta seção num banco
criado pelo DDL do kit (ou pela versão anterior dele). Ele pode rodar mais de uma
vez: só cria o que falta, recria a view e não sobrescreve nenhum valor da
`apiDetalhe`.

Rode-o no banco do sistema pelo cliente MySQL que você já usa (o cliente
`mysql` ou o phpMyAdmin, com o banco do sistema selecionado). No fim, ele
mostra as três conferências do item 2.5.

### 2.1 Colunas novas em `notafiscal`

31 colunas, todas `NULL` e sem valor padrão: as 30 dos campos da nota
(`nfsregaptribsn` a `nfsvretcsll`, lista e formatos em
`docs/estrutura-das-aplicacoes.md`, seção 8.1) e `nfs_itmpesid`, a pessoa
que é intermediário da nota, com chave estrangeira `fk_nfs_itm` para
`pessoa` e índice `idx_nfs_itm`.

Se a sua tabela já tiver uma coluna com um desses nomes (por exemplo
`nfsvtottribfed`, usada com `LWNFSE_COLUNAS_V_TOT_TRIB`), o script a
mantém como está.

### 2.2 View de leitura

**View do kit.** O script recria a `notafiscal_vw` igual à de
`banco/lwnfse_core.sql`: `nf.*` passa a trazer as colunas novas, e o
intermediário entra por `LEFT JOIN`, com os 11 alias `itm*`. Com o `LEFT
JOIN`, a view deixa de ser gravável; o formulário da nota é da tabela
`notafiscal` (seção 6).

**View própria de um sistema existente.** Se a sua `notafiscal_vw` é uma
view sobre as suas tabelas, **não rode a seção 4 do script** (ela
substituiria a sua view). Em vez disso:

- acrescente à sua tabela de notas só as colunas que você vai usar (ou
  exponha colunas que você já tem, com o nome fixo, por alias:
  `AS nfsvretirrf`); coluna que a view não expõe é simplesmente não
  informada;
- depois do `ALTER TABLE`, recrie a sua view (`CREATE OR REPLACE VIEW`),
  mesmo que ela use `nf.*` ou `SELECT *`: o MySQL fixa a lista de colunas
  quando a view é criada, e a coluna acrescentada depois só aparece nela
  quando a view é recriada. A conferência 10.5 (item 2.5) mostra quais
  colunas a view expõe; coluna que não aparece ali não vai na nota;
- para o intermediário, acrescente à view o `LEFT JOIN` com a sua tabela de
  pessoas e os alias, como no modelo abaixo (troque os nomes entre `< >`
  pelos seus):

```sql
SELECT ...,
       i.<id> AS itmid, i.<nome> AS itmnome, i.<cpf_cnpj> AS itmcpfcnpj,
       i.<email> AS itmemail, i.<telefone> AS itmtelefone, i.<cep> AS itmcep,
       i.<logradouro> AS itmlogradouro, i.<numero> AS itmnumero,
       i.<complemento> AS itmcomplemento, i.<bairro> AS itmbairro,
       i.<codigo_ibge> AS itmcodigomunicipio
  FROM ...
  LEFT JOIN <pessoas> i ON <nota>.<coluna_do_intermediario> = i.<id>
```

`LEFT JOIN`, nunca `JOIN`: com `JOIN`, nota sem intermediário some da view.

### 2.3 `nfslwocorridoem`

Coluna `CHAR(26)` que guarda, em UTC, o `ocorridoEm` do último evento de
webhook aplicado. O DDL do kit já a cria; o script a cria só se faltar
(origem A instalada antes dela). Confira também a `nfsapicodigo
VARCHAR(45)`, pedida no BLOCO 0 de `aplicacoes/botoes-e-aplicacoes.php`.

### 2.4 Chaves da `apiDetalhe`

- **Origem A:** o script acrescenta, com `INSERT IGNORE`, as dez chaves dos
  dados fiscais do prestador na nota, todas **desligadas**
  (`LWNFSE_ENVIAR_REG_AP_TRIB_SN` a `LWNFSE_COLUNAS_V_TOT_TRIB`; ver
  `docs/estrutura-das-aplicacoes.md`, seção 6). Desligadas, nada muda no
  envio. Chave que já exista não é tocada.
- **Origem B:** você já tem as dez; o script não muda nada.
- A 1.1.0 e a 1.2.0 **não criam chave nova**.
- **Chaves que a 1.2.0 deixou de ler.** `LWNFSE_EXIGIR_TOMADOR_ENDERECO` e
  `LWNFSE_EXIGIR_NBS` não são mais lidas pela biblioteca: se existirem na
  sua `apiDetalhe`, ficam sem efeito, ligadas ou não, e o script não as
  apaga. A remoção é opcional e só depois de decidido que não haverá
  volta à versão anterior (seção 9), porque a versão anterior lê chave
  ausente como desligada. Anote antes o valor delas (a cópia da seção 1
  também o guarda). Para remover (`apd_apiid` 5 é a API LideraNota, como
  no script):

  ```sql
  DELETE FROM apiDetalhe WHERE apd_apiid = 5 AND apdparametro IN ('LWNFSE_EXIGIR_TOMADOR_ENDERECO', 'LWNFSE_EXIGIR_NBS');
  ```

### 2.5 Conferências

As mesmas do DDL do kit:

| Conferência | Resultado esperado |
|---|---|
| 10.2 — linhas e notas da view | as duas contagens iguais (uma linha por nota) |
| 10.3 — colunas obrigatórias do contrato de leitura | 32 |
| 10.5 — colunas opcionais que a view expõe | 41 com a view do kit; numa view própria, as que você expôs |

As conferências 10.3 e 10.5 mostram o banco na coluna `banco`, uma linha
por banco que tenha a `notafiscal_vw`: confira a linha do banco do
sistema. Elas não usam `DATABASE()` e dão o mesmo resultado no cliente
`mysql` e no phpMyAdmin.

Se você copiou as conferências de uma versão anterior do kit e as roda no
phpMyAdmin, elas podem dar 0 com a migração correta: o phpMyAdmin roda no
contexto `information_schema` a consulta que cita essa base no `FROM`, e
`DATABASE()` passa a devolver `information_schema`. Use as consultas desta
versão. Para conferir com uma consulta própria, troque `DATABASE()` pelo
nome do banco entre aspas (`TABLE_SCHEMA = 'nome_do_seu_banco'`).

---

## 3. Troca da biblioteca

1. No ScriptCase, em *Programação > Bibliotecas > Bibliotecas do projeto*,
   substitua o conteúdo da biblioteca pelo de `biblioteca/lwNFSE_core.php`
   desta versão. Mantenha o mesmo nome de biblioteca.
2. **Origem A:** se o seu projeto tinha a biblioteca com outro nome de
   arquivo, ou duas cópias dela, deixe só uma, anexada a todas as
   aplicações que a usam.
3. **Confira as funções auxiliares.** A biblioteca não define
   `exibirMsgConfirmacao`, `lw_lookup` e `lw_select`: elas têm de existir
   no seu projeto. O projeto do `.zip` da Release as traz. O que cada uma
   faz está em `docs/estrutura-das-aplicacoes.md`, "Funções auxiliares do
   projeto".
4. A conferência de `lwnfse_versao()` (`kit-1.2.0-core`) só vale depois de
   regenerar as aplicações (seção 7).

---

## 4. Botões e aplicações

Os trechos ficam em `aplicacoes/botoes-e-aplicacoes.php`. O jeito mais
seguro é **substituir cada bloco inteiro** pelo desta versão (copiar o que
está entre `// ===== BLOCO n =====` e `// ===== FIM DO BLOCO n =====`).
A tabela diz o que muda em cada um, para você conferir o que está trocando.

| Bloco | Origem A | Origem B | Origem C |
|---|---|---|---|
| 0 — pré-requisitos | Só texto dos comentários (itens 0.1 e 0.2) | Nada | Nada |
| 1 — Registrar nota | Só o texto das mensagens ao usuário (passam a citar a "API LideraNota") | Nada | Nada |
| 2 — Consultar nota | Só o texto das mensagens | Nada | Nada |
| 3 — Cancelar nota | Só o texto das mensagens e dos comentários | Nada | Nada |
| 4 — DANFSe em PDF | Seis `preg_replace` passam a `lwnfse_preg` (abaixo) e o texto das mensagens | Nada | Nada |
| 5 — XML | Os mesmos seis `preg_replace` do bloco 4 e o texto das mensagens | Nada | Nada |
| 6 — webhook | Só o prefixo das mensagens de `error_log` (seção 5) | Nada | Nada |
| 7 — formulário da nota | Novo: só configuração (seção 6) | Novo: só configuração (seção 6) | Nada |

Nenhum bloco depende de função nova da biblioteca: um bloco antigo
continua funcionando com a biblioteca nova, e por isso a ordem entre as
seções 3 e 4 não importa.

### 4.1 Blocos 4 e 5 — origem A

`preg_replace` devolve `null` quando o padrão falha, e o nome do arquivo
sairia vazio. `lwnfse_preg` devolve o texto original nesse caso
(`RESTRICOES-SCRIPTCASE.md`, item 11). As seis linhas, nos dois blocos:

Antes:

```php
$numero = preg_replace('/\D/', '', (string) (isset($nota['nfsnumero']) ? $nota['nfsnumero'] : ''));
$cliente = preg_replace('#[/\\\\:*?"<>|]#', ' ', $cliente);
$cliente = preg_replace('/[\x00-\x1F\x7F]/', '', $cliente);
$cliente = trim(preg_replace('/\s+/', ' ', $cliente));
$curto = preg_replace('/^(.{0,60}).*$/us', '$1', $cliente);
$nomeAscii = preg_replace('/[^\x20-\x7E]/', '', $nomeAscii);
```

Depois:

```php
$numero = lwnfse_preg('/\D/', '', (string) (isset($nota['nfsnumero']) ? $nota['nfsnumero'] : ''));
$cliente = lwnfse_preg('#[/\\\\:*?"<>|]#', ' ', $cliente);
$cliente = lwnfse_preg('/[\x00-\x1F\x7F]/', '', $cliente);
$cliente = trim(lwnfse_preg('/\s+/', ' ', $cliente));
$curto = lwnfse_preg('/^(.{0,60}).*$/us', '$1', $cliente);
$nomeAscii = lwnfse_preg('/[^\x20-\x7E]/', '', $nomeAscii);
```

### 4.2 Mensagens — origem A

Nos blocos 1 a 5, as mensagens mostradas ao usuário e as de erro HTTP das
blanks passaram a dizer "API LideraNota". A troca é só de texto; o
comportamento é o mesmo. Substituindo o bloco inteiro, elas vêm junto.

### 4.3 Origem B

O código dos blocos 0 a 6 é o mesmo da 1.0.0; só o cabeçalho do arquivo
cita a versão nova. Não é preciso recolar nenhum bloco.

### 4.4 Origem C

O código dos blocos 0 a 7 é o mesmo da 1.1.0; só o cabeçalho do arquivo
cita a versão nova. Não é preciso recolar nenhum bloco.

---

## 5. Blank do webhook

- **Origens B e C:** nada muda.
- **Origem A:** só as três mensagens de `error_log`, que passam a começar
  por `LideraNota webhook:`. O resto do bloco 6 é igual.
- Em qualquer origem, confira depois de regenerar: *Aplicação >
  Propriedades > Segurança*, "Usa segurança" = **NÃO**, e cabeçalho e
  rodapé desligados (`RESTRICOES-SCRIPTCASE.md`, item 9). Com a segurança
  ligada, o ScriptCase responde a tela de login com 200 e o evento se
  perde.

---

## 6. Formulário da nota

**Origem C:** nada muda; o formulário montado para a 1.1.0 serve como
está.

Nas origens A e B, o BLOCO 7 de `aplicacoes/botoes-e-aplicacoes.php` lista
os campos. Em resumo:

1. O `notafiscalForm` continua sobre a **tabela** `notafiscal`. Se ele
   estiver sobre a view, troque para a tabela: a view nova não é gravável.
2. Acrescente ao formulário os campos novos que o prestador vai usar, por
   grupo (emitente, total dos tributos, ISSQN, PIS/COFINS e retenções,
   IBS/CBS). Nenhum é obrigatório. Formatos e valores aceitos:
   `docs/estrutura-das-aplicacoes.md`, seção 8.1.
3. Intermediário: campo `nfs_itmpesid` com lookup de pessoa, com opção em
   branco. Diferente do lookup do tomador, ele filtra `pesativo = 1` (SQL
   no item 7.4 do BLOCO 7).
4. **Campo vazio tem de gravar `NULL`.** Salve uma nota com todos os campos
   novos em branco e confira no banco que eles ficaram `NULL`, não `0` nem
   `0.00`. Isso importa em dois campos: `nfsregaptribsn = 0` desliga na
   nota o `regApTribSN` que a `apiDetalhe` liga, e `nfstpretpiscofins = 0`
   é uma declaração ao fisco. Nos demais, um `0` gravado por engano vira
   erro visível na emissão.
5. Nenhum evento novo é necessário. Se você criar um, nenhuma variável pode
   ter nome de campo (`$nfsvretcp`, `$itmnome` e afins estão proibidas).

---

## 7. Regeração de todas as aplicações

O ScriptCase congela uma cópia da biblioteca em cada aplicação gerada.
**Regenere todas as aplicações do projeto**, não só as que você alterou:
formulários, grids, blanks de documento e a blank do webhook. Depois, em
cada uma, confira que `lwnfse_versao()` devolve `kit-1.2.0-core`.

---

## 8. Conferência depois da migração

Faça na cópia do sistema, em homologação.

1. **Nota sem coluna nova sai como antes.** Escolha uma nota pendente que
   não use nenhuma coluna nova e compare o corpo montado antes e depois da
   migração:
   - pelo log de depuração: com `lwnfse_debug(true)` no botão "Registrar
     nota" (BLOCO 1), a linha "registrar: montagem de ..." mostra a nota
     montada; ou
   - sem enviar nada à API, numa blank temporária (apague-a depois):

     ```php
     $lwnotas = lwnfse_carregar_notas(123, false); // troque 123 pelo nfsid
     $cfg = lwnfse_carregar_config();
     foreach ($lwnotas as $lwnumero => $lwlinha) {
         $lwmontada = lwnfse_montar_nota($lwlinha, $cfg);
         echo '<pre>' . htmlspecialchars(lwnfse_json($lwmontada['nota'])) . '</pre>';
         echo '<pre>' . htmlspecialchars(lwnfse_erros_em_texto($lwmontada['erros'])) . '</pre>';
     }
     ```

   Rode o mesmo trecho antes (com a biblioteca anterior) e depois. O corpo
   e os erros têm de ser idênticos, **exceto** nos casos da seção
   "Mudança de comportamento" da entrada 1.2.0 do `CHANGELOG.md`: nota que
   parava numa recusa retirada passa a ter corpo, e número com casa
   significativa além da segunda passa a dar erro.
2. **Nota com coluna nova leva o campo.** Preencha numa nota uma coluna de
   um campo que o perfil do prestador admite (por exemplo `nfsemitim`, a
   Inscrição Municipal) e confira que o corpo montado passa a trazer o
   campo, e só ele. Esvazie a coluna e confira que o corpo volta ao de
   antes.
3. **Campo vazio grava `NULL`** (seção 6, item 4).
4. **Chaves que a 1.2.0 deixou de ler.** Se você tinha
   `LWNFSE_EXIGIR_NBS` ou `LWNFSE_EXIGIR_TOMADOR_ENDERECO` ligada, confira
   que uma nota sem NBS ou sem endereço do tomador não é mais recusada
   antes do envio e segue para a API, que decide.
5. **Verificador sem ERRO.** Se você mantém código próprio no projeto,
   rode o verificador sobre ele com as colunas do DDL (README, seção
   "Verificador e testes"): zero ERRO.
6. Emita, receba a autorização pelo webhook e baixe o DANFSe e o XML de
   uma nota, como na implantação.

---

## 9. Volta à versão anterior

1. **Projeto:** importe a exportação feita na seção 1 (biblioteca e
   aplicações anteriores) e **regenere todas as aplicações**. Confira
   `lwnfse_versao()` em cada uma.
2. **Origem C — banco: nada a desfazer.** A 1.2.0 não mudou o banco;
   depois de regenerar, `lwnfse_versao()` volta a devolver
   `kit-1.1.0-core`.
3. **Chaves apagadas (qualquer origem).** Se você apagou
   `LWNFSE_EXIGIR_TOMADOR_ENDERECO` e `LWNFSE_EXIGIR_NBS` (item 2.4),
   reinsira-as com o valor que tinham, anotado ou tirado da cópia da
   seção 1; sem elas, a versão anterior as lê como desligadas:

   ```sql
   INSERT INTO apiDetalhe (apd_apiid, apdparametro, apdvalor) VALUES
     (5, 'LWNFSE_EXIGIR_TOMADOR_ENDERECO', '<valor anterior>'),
     (5, 'LWNFSE_EXIGIR_NBS', '<valor anterior>');
   ```

4. **Origens A e B — banco: as colunas novas podem ficar.** A biblioteca
   anterior lê a view por `SELECT *` e ignora coluna que não conhece, e
   nenhum nome novo coincide com variável dela. A view nova também pode
   ficar. As chaves da `apiDetalhe` acrescentadas na origem A estão
   desligadas e não são lidas pela biblioteca anterior.
5. **Remoção opcional (origens A e B).** Para deixar o banco como antes,
   confira primeiro que nenhuma dessas colunas é sua (seção 2.1). Depois, com a emissão
   parada, faça os dois passos abaixo nesta ordem, um logo após o outro:
   **primeiro remova as colunas, depois volte a view.**

   a. Remova a chave estrangeira, o índice e as colunas:

```sql
ALTER TABLE `notafiscal`
  DROP FOREIGN KEY `fk_nfs_itm`;
ALTER TABLE `notafiscal`
  DROP KEY `idx_nfs_itm`,
  DROP COLUMN `nfs_itmpesid`,
  DROP COLUMN `nfsregaptribsn`, DROP COLUMN `nfsenviarim`, DROP COLUMN `nfsemitim`,
  DROP COLUMN `nfsibscbsenviar`, DROP COLUMN `nfsibscbscindop`, DROP COLUMN `nfsibscbscst`,
  DROP COLUMN `nfsibscbscclasstrib`, DROP COLUMN `nfstottribformato`, DROP COLUMN `nfsptottribsn`,
  DROP COLUMN `nfsptottribfed`, DROP COLUMN `nfsptottribest`, DROP COLUMN `nfsptottribmun`,
  DROP COLUMN `nfsvtottribfed`, DROP COLUMN `nfsvtottribest`, DROP COLUMN `nfsvtottribmun`,
  DROP COLUMN `nfstribissqn`, DROP COLUMN `nfstpimunidade`, DROP COLUMN `nfstpsusp`,
  DROP COLUMN `nfsnprocesso`, DROP COLUMN `nfstpretissqn`, DROP COLUMN `nfspiscofinscst`,
  DROP COLUMN `nfsvbcpiscofins`, DROP COLUMN `nfspaliqpis`, DROP COLUMN `nfspaliqcofins`,
  DROP COLUMN `nfsvpis`, DROP COLUMN `nfsvcofins`, DROP COLUMN `nfstpretpiscofins`,
  DROP COLUMN `nfsvretcp`, DROP COLUMN `nfsvretirrf`, DROP COLUMN `nfsvretcsll`;
```

   b. Só então volte a view: rode o `CREATE OR REPLACE VIEW` da sua versão
   anterior, sem o `LEFT JOIN` do intermediário.

   A ordem importa. O MySQL troca o `nf.*` da view pela lista das colunas
   que a tabela tem no momento em que a view é criada. Se a view anterior
   for recriada antes da remoção, ela passa a citar as colunas novas, e o
   `DROP COLUMN` seguinte a deixa inválida: toda leitura dela dá erro
   (`ERROR 1356`) e a emissão para. Entre os passos a e b a view também
   fica inválida, por isso os dois vão seguidos; depois do passo b, a view
   volta a ser gravável, como era.

   `nfslwocorridoem` não entra na remoção: a biblioteca anterior também a
   usa. Se o banco ficar estranho, volte a cópia feita na seção 1.
