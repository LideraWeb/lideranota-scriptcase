# Restrições do ScriptCase — armadilhas em bibliotecas internas

Kit 1.1.0. Achados reais na construção da `lwNFSE_core.php` deste kit —
uma biblioteca interna de projeto, ~2.500 linhas, usada por formulários,
grids e aplicações blank. Cada item abaixo custou pelo menos uma versão
quebrada.

**Para quem programa (pessoa ou agente de IA):** leia antes de escrever ou alterar qualquer código que
vá rodar dentro do ScriptCase. Os itens 1 a 4 quebram em produção de
formas que nenhum `php -l` local detecta.

Ambiente de origem: ScriptCase v10 / PHP 8.2, MySQL e MariaDB.

---

## Tabela-resumo

Versão observada em todos os itens: **ScriptCase v10, PHP 8.2**. Deduzida
do caminho do arquivo gerado num erro de produção (pasta de instalação
`v10-php82`, arquivo `notafiscalForm_apl.php`), não de uma tela de versão. Onde o comportamento é do PHP e não do ScriptCase, está dito.

| # | Limitação | Sintoma | Contorno adotado | Afetado |
|---|---|---|---|---|
| 1a | `sc_exec_sql` é macro: expande para bloco de comandos, não é expressão | `Parse error: Unclosed '{' ... does not match ')'` no `_apl.php` gerado | `if/else` com a macro em comando próprio | `lwnfse_db_executar()`; apareceu no `notafiscalForm` |
| 1b | O parser separa argumentos por vírgula, sem entender aspas nem parênteses | SQL mutilada ou parse error; vírgula em string vira separador | SQL montada em variável antes; macro recebe só a variável | blocos 4, 5 e 6 (`lwnfse_danfe_pdf_blank`, `lwnfse_xml_blank`, `lwnfse_webhook_blank`) |
| 1c | 2º argumento (conexão) precisa ser literal, não variável | `syntax error, unexpected token ","`; gera `$nm_select = $sql, $conexao;` | Removida a conexão por configuração; usa a conexão padrão da aplicação | `lwnfse_db_executar()`; matou a chave `LWNFSE_CONEXAO` |
| 1d | A macro não devolve valor; a expansão começa em `$nm_select = $sql` | `$r = sc_exec_sql($sql)` recebe a **SQL**, não o resultado — truthy, passa despercebido | `return true` explícito; nenhum chamador usa o retorno | `lwnfse_db_executar()` |
| 2 | Variável homônima de campo vira `$this->campo`, e a reescrita é **parcial** | `Undefined variable: nfsid` só em execução, só na app cujo campo colide | Renomeadas `$nfsid`→`$lwnfsid`, `$pesid`→`$lwpesid`; teste varre o fonte | toda a biblioteca (78 + 5 ocorrências); apareceu em `emitirNotaFiscalNacional()` no `notafiscalForm` |
| 3 | `?>` dentro de comentário `//` encerra o modo PHP — **do PHP**, não do ScriptCase | O resto do arquivo sai como texto | Texto "tag de fechamento" por extenso no comentário | bloco 4 (`lwnfse_danfe_pdf_blank`) |
| 4 | Cada aplicação gerada congela um **snapshot** da biblioteca | HTTP 500 mudo ao chamar função nova (`Call to undefined function`, escondido por `display_errors=0`) | Código de aplicação autossuficiente; `lwnfse_versao()` identifica a cópia; regenerar sempre | `lwnfse_danfe_pdf_blank` |
| 5 | Introspecção não funciona em biblioteca interna | `ReflectionFunction` → tela branca; `get_defined_functions()` → vazio; `function_exists()` → `false` para função que acabou de rodar | Abandonada; depuração por `echo`/`print_r` próprios | depuração de `emitirNotaFiscalNacional()` e `lwnfse_gravar_resultado()` |
| 6a | `sc_download()` não existe | chamada falha | `Content-Disposition: attachment`, ou Blob + `<a download>` | `lwnfse_xml_blank` |
| 6b | `sc_ajax_message()` fora de escopo em alguns contextos | macro indisponível | Função única do projeto (`exibirMsgConfirmacao`) centraliza a mensagem | botões do `notafiscalForm` (blocos 1 a 3) |
| 7 | `CURLOPT_*` como **chave de array** falha (em PHP puro funciona: `CURLOPT_URL` = 10002) | `curl_setopt_array()` não aplica as opções | Um `curl_setopt()` por opção, constante como **argumento**; sem inteiros mágicos | `lwnfse_chamar()` |
| 8 | Blank binária: `display_errors=0` + buffer e template do ScriptCase | 500 mudo; HTML do template corrompe o início do arquivo | `ob_end_clean()` em laço, `headers_sent()` antes de emitir, cabeçalho e rodapé desligados | `lwnfse_danfe_pdf_blank`, `lwnfse_xml_blank` |
| 9 | Blank com "Usa segurança" ligada devolve **tela de login com HTTP 200** | Webhook dado como entregue; evento perdido em silêncio, sem reentrega | "Usa segurança": NÃO | `lwnfse_webhook_blank` |
| 10 | `<\/script>` só vale em string JS; em HTML cru o `<script>` não fecha | JS nunca executa, sem erro | `'</scr', 'ipt>'` | bloco 4 |
| 11 | `\p{C}` exige PCRE com UCP; sem ele `preg_replace` devolve `null` — **do PHP** | Campo chega **vazio** na API, sem aviso | Faixas `\x{...}` explícitas + wrapper que preserva o original | `lwnfse_texto_latin1()`, `lwnfse_preg()` |

---

## Como classificar o que está aqui

| Marca | Significado |
|---|---|
| **Confirmado** | reproduzido, com a mensagem de erro exata |
| **Observado** | visto em produção, causa inferida, não reproduzido isoladamente |

O ScriptCase **transpila** o código: o que você escreve num evento, botão
ou biblioteca é reescrito e inserido num arquivo gerado
(`<app>_apl.php`). Quase tudo abaixo vem dessa etapa. Por isso o código
pode estar correto como PHP e ainda assim falhar.

---

## 1. `sc_exec_sql` é macro, não função — **Confirmado**

O ScriptCase substitui a chamada, **antes de compilar**, por um bloco de
comandos:

```php
$nm_select = $sql;
$_SESSION['scriptcase']['sc_sql_ult_comando'] = $nm_select;
$_SESSION['scriptcase']['sc_sql_ult_conexao'] = '';
$rf = $this->Db->Execute($nm_select);
if ($rf === false) { /* ... */ exit; }
$rf->Close();
```

Bloco de comandos não é expressão. Daí três proibições.

### 1a. Nunca em expressão

```php
// QUEBRA
$r = ($conexao === null) ? sc_exec_sql($sql) : sc_exec_sql($sql, $conexao);
// Parse error: Unclosed '{' on line N does not match ')'
```

```php
// CORRETO
if ($conexao === null) {
    sc_exec_sql($sql);
} else {
    sc_exec_sql($sql, 'nome_literal');
}
```

Vale para ternário, lado direito de atribuição e concatenação.

### 1b. Nenhuma vírgula dentro dos parênteses

O parser separa argumentos por vírgula **sem entender aspas nem
parênteses aninhados**. Vírgula dentro de string literal vira separador
falso.

```php
// QUEBRA
sc_exec_sql("UPDATE t SET obs = 'erro, grave' WHERE id = $id");
sc_exec_sql("UPDATE t SET a = '" . addslashes($x) . "' WHERE id = $id");
```

```php
// CORRETO — monte a SQL fora, passe uma variável simples
$sql = "UPDATE t SET obs = 'erro, grave' WHERE id = " . $id;
sc_exec_sql($sql);
```

### 1c. O nome da conexão precisa ser literal

```php
// QUEBRA
sc_exec_sql($sql, $conexao);
// -> $nm_select = $sql, $conexao;
// -> syntax error, unexpected token ","
```

Com variável o parser não a reconhece como conexão: concatena os dois
argumentos no primeiro e deixa `sc_sql_ult_conexao` vazio.

**Consequência de projeto:** conexão vinda de configuração é impossível.
Se o projeto tem várias conexões, resolva nas propriedades da aplicação,
não no código.

### 1d. A macro não devolve valor

A expansão termina em `$rf->Close()`, sem `return`. Então:

```php
$r = sc_exec_sql($sql);   // $r recebe a SQL, porque a expansão
                          // começa com $nm_select = $sql
```

Isso **compila** e passa despercebido: `$r` é truthy, e quem testar
`if ($r)` acha que deu certo. Erro de banco o ScriptCase trata dentro do
bloco expandido, com `exit`.

> A mesma lógica vale para qualquer macro `sc_*`. Trate todas como
> comando isolado com argumentos literais ou variáveis simples.

---

## 2. Variável homônima de campo vira `$this->campo` — **Confirmado**

O ScriptCase reescreve **qualquer variável cujo nome seja igual a um
campo da aplicação**. E reescreve de forma **incompleta**.

Visto num `notafiscalForm` cujo campo é `nfsid`:

```php
// escrito
foreach ($notas as $nfsid => $nota) {
    $this->lwnfse_log('montagem de ' . $nfsid, ...);

// gerado
foreach ($notas as $this->nfsid => $nota) {   // reescreveu
    $this->lwnfse_log('montagem de ' . $nfsid, ...);   // NÃO reescreveu
// -> Undefined variable: nfsid
```

**É a pior das armadilhas**, porque o arquivo compila e só falha em
execução, na aplicação específica cujo campo colide.

**Regra:** nenhuma variável pode ter nome de coluna. Use prefixo —
`$lwnfsid`, `$lwpesid`.

Na `lwNFSE_core.php` havia duas colisões: `$nfsid` (78 ocorrências) e
`$pesid` (5).

**Nomes que o kit acrescenta.** As colunas opcionais da nota (`nfsvretcp`,
`nfstpretissqn` e as demais da seção 8 de `docs/estrutura-das-aplicacoes.md`)
e os alias do intermediário (`itmid`, `itmnome` e os outros `itm*`) também
são campos: `$nfsvretcp`, `$itmnome` e afins estão proibidos na biblioteca,
nos botões e nos eventos do `notafiscalForm`. O verificador os conhece sem
configuração, porque `tools/colunas_do_ddl.php` lê as colunas e os alias
do DDL.

O prefixo do intermediário é `itm`, com três letras como `nfs`, `pes` e
`emp`, e não `int`: `$inteiro` já existe na biblioteca e o modo
`--prefixos` do verificador casaria com ele.

---

## 3. `?>` dentro de comentário `//` encerra o modo PHP — **Confirmado**

Comportamento do próprio PHP, não do ScriptCase. Reproduzido em 8.3:

```php
<?php
$x = 1;
// comentario mencionando "?>" no meio
$y = 2;
echo "nunca chego aqui\n";
```

Saída: `" no meio` seguido do resto do arquivo **como texto**.

Só `/* */` protege. Numa biblioteca que fala sobre a própria tag de
fechamento, isso aparece naturalmente.

> No ScriptCase não quebrou, provavelmente porque ele remove comentários
> ao gerar — mas o arquivo fonte distribuído quebra em PHP comum. Se o
> projeto exige comentários `//`, escreva "tag de fechamento" por extenso.

---

## 4. Cada aplicação carrega um snapshot da biblioteca — **Confirmado**

O ScriptCase **congela uma cópia** da biblioteca dentro de cada aplicação
gerada. Alterar a biblioteca não altera as aplicações já geradas.

Sintoma: a aplicação chama uma função que você acabou de criar e recebe
**HTTP 500 sem mensagem** (porque `display_errors` está desligado nas
blanks). O erro real é `Call to undefined function`.

**Regra:** regenere as aplicações a cada alteração da biblioteca.

**Consequência de projeto, mais importante que a regra:** código colado
em aplicação (botão, blank) **não deve depender de função nova da
biblioteca**. Se depender, o par vira acoplado e a falha é silenciosa.
Prefira código autossuficiente na aplicação, mesmo ao custo de duplicar
lógica — e trave a duplicação com teste (ver item 12).

Marque a versão numa função (`lwnfse_versao()`) para saber qual cópia
está no ar.

---

## 5. Introspecção não é confiável — **Observado**

Dentro de biblioteca interna:

| Chamada | Resultado observado |
|---|---|
| `ReflectionFunction` | tela branca |
| `get_defined_functions()` | lista vazia |
| `function_exists('x')` | `false` para função que acabou de executar |

**Não use introspecção para decidir fluxo.** Nem para degradar
graciosamente quando uma função pode não existir — o teste mente.

Para depurar, instrumente o código com `echo`/`print_r` próprios, sem
depender de helper do projeto.

---

## 6. Funções que não existem

| Chamada | Situação |
|---|---|
| `sc_download()` | **não existe** — Observado |
| `sc_ajax_message()` | fora de escopo em alguns contextos — Observado |

Para forçar download de um arquivo gerado, use header
`Content-Disposition: attachment` ou Blob + `<a download>` no navegador.

Para mensagem ao usuário, centralize numa função só do projeto e troque
num lugar quando o escopo mudar.

---

## 7. `CURLOPT_*` como chave de array — **Observado**

```php
// falha no ScriptCase
curl_setopt_array($ch, array(CURLOPT_URL => $url, CURLOPT_POST => true));

// funciona
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POST, true);
```

Controle: em PHP puro 8.3, `array(CURLOPT_URL => 'x')` produz a chave
`10002` normalmente. Então a falha é da etapa de transpilação.

Contorno popular é usar os inteiros mágicos (`10002`, `10015`, `10023`).
**Não faça isso**: as constantes funcionam como **argumento**, e o inteiro
mágico destrói a legibilidade.

---

## 8. Aplicações blank que servem binário

Checklist para servir PDF, XML ou qualquer arquivo:

```php
ini_set('display_errors', '0');   // erro impresso corrompe o binário

// ... obter os bytes ...

while (ob_get_level() > 0) {      // esvazia o buffer do template
    ob_end_clean();
}
if (headers_sent()) {             // algo já imprimiu: abortar
    exit;
}
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('X-Content-Type-Options: nosniff');
echo $pdf;
exit;
```

Em **Aplicação > Propriedades**, desligue cabeçalho e rodapé. Qualquer
HTML do template vira lixo no início do arquivo — e a quebra de linha
depois da tag de fechamento da biblioteca também.

O `display_errors` desligado é o que transforma todo erro em **500 mudo**.
Para diagnosticar, ligue temporariamente — e **desligue de volta**, porque
erro impresso no meio de um PDF corrompe o arquivo.

---

## 9. Blank como endpoint de webhook — **Confirmado**

**Aplicação > Propriedades > Segurança → "Usa segurança": NÃO.**

O endpoint é chamado por servidor, não por navegador logado. Com a
segurança ligada o ScriptCase devolve a **tela de login**, que é **HTTP
200** — e 200 significa "entregue" para quem envia. O evento se perde em
silêncio e nunca é reentregue.

É a falha mais cara da lista: não gera erro, não gera log, e só aparece
quando alguém nota que notas pararam de atualizar.

Cabeçalho e rodapé também desligados.

---

## 10. Buffer de saída e HTML gerado por PHP

Ao montar HTML dentro de PHP, `</script>` fecha o bloco de script mesmo
dentro de string PHP. O escape `<\/script>` **só vale dentro de string
JavaScript** — em HTML cru ele produz um fechamento inválido e o script
nunca executa, silenciosamente.

```php
// QUEBRA (o <script> nunca fecha)
echo '<script>...</script>';        // se dentro de outro contexto
echo '<script>...<\/script>';       // inválido em HTML

// CORRETO
echo '<script>...</scr', 'ipt>';
```

---

## 11. PCRE sem UCP — **Confirmado**

`\p{C}` e `\P{C}` exigem PCRE compilado com UCP. Onde não há, o padrão
**não compila**, `preg_replace` devolve `null`, e `null` vira string vazia
sem aviso: o campo chega vazio na API.

```php
// evitar
preg_replace('/\p{C}/u', '', $texto);

// usar faixas explícitas
preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}]/u', '', $texto);
```

Mais geral: **`preg_replace` devolve `null` em erro**. Envolva num wrapper
que preserve o original:

```php
function lwnfse_preg($padrao, $troca, $texto)
{
    $r = preg_replace($padrao, $troca, $texto);
    return ($r === null) ? $texto : $r;
}
```

---

## 12. Verificações automáticas

Há um verificador pronto neste repositório: **`tools/scriptcase_lint.php`**.
Roda em PHP comum, fora do ScriptCase, e serve em CI. Os nomes de coluna
saem do próprio DDL do kit, por `tools/colunas_do_ddl.php`:

```
php tools/scriptcase_lint.php --auto-teste
php tools/colunas_do_ddl.php banco/lwnfse_core.sql > colunas.txt
php tools/scriptcase_lint.php biblioteca/ aplicacoes/ --campos-arquivo=colunas.txt
```

A CI de todo pull request roda os três comandos nessa ordem (o lint do kit
só roda se o `--auto-teste` passar) e reprova o pull request com ERRO.

Sai com 0 quando não há ERRO, 1 quando há. AVISO não altera o código de
saída.

Cobre as regras 1a, 1b, 1c, 1d, 2, 3, 5, 7 e 11 desta lista. As demais
(4, 6, 8, 9, 10) dependem de configuração da aplicação ou de inspeção
visual e estão no checklist abaixo.

**`--auto-teste` injeta cada armadilha num fonte de mentira e confirma
que a regra acusa**, mais um controle negativo com código correto. Rode
antes de confiar no resultado: regra que nunca falhou não foi testada.
Construindo estas regras, quatro passaram por engano — uma casava prefixo
em vez de nome de coluna, outra lia o fonte como texto e acusava os
próprios comentários, outra procurava a tag de fechamento dentro de um
comentário de onde o lexer já a tinha removido, e outra tratava
`function_exists('mb_strtolower')` como se fosse função do projeto.

Precisão de `--campos` e `--prefixos`: passar os nomes reais das colunas
é melhor. O modo por prefixo infere dos literais do fonte e pode gerar
falso positivo.

### Se preferir embutir no seu próprio suíte



Estas rodam no suíte de testes e falham se alguém reintroduzir a
armadilha. **Copie para qualquer projeto ScriptCase.**

Varre **tokens**, não texto: comentários que explicam a armadilha contêm
exemplos das formas proibidas e um `grep` os acusaria.

```php
$fonte = file_get_contents(__DIR__ . '/MinhaBiblioteca.php');
$colunas = array();
$variaveis = array();
$codigo = '';
foreach (token_get_all($fonte) as $t) {
    if (!is_array($t)) { $codigo .= $t; continue; }
    if ($t[0] === T_COMMENT || $t[0] === T_DOC_COMMENT) { continue; }
    $codigo .= $t[1];
    if ($t[0] === T_CONSTANT_ENCAPSED_STRING || $t[0] === T_ENCAPSED_AND_WHITESPACE) {
        // prefixos das tabelas do projeto
        if (preg_match_all('/\b((?:nfs|pes|emp)[a-z0-9_]{2,})\b/', $t[1], $mc)) {
            foreach ($mc[1] as $c) { $colunas[strtolower($c)] = true; }
        }
    } elseif ($t[0] === T_VARIABLE) {
        $variaveis[strtolower(ltrim($t[1], '$'))] = true;
    }
}

// item 2: nenhuma variável com nome de coluna
assert(count(array_intersect_key($variaveis, $colunas)) === 0);

// item 1a: macro nunca em expressão
assert(preg_match('/\?\s*sc_exec_sql|=\s*sc_exec_sql|\.\s*sc_exec_sql/', $codigo) === 0);

// item 1b/1c: argumento é uma variável simples
preg_match_all('/sc_exec_sql\s*\(([^;\n]*)\)\s*;/', $codigo, $mm);
foreach ($mm[1] as $arg) {
    assert(preg_match('/[,.\'"]/', $arg) === 0);
}
```

**Verifique que o teste pega a regressão** antes de confiar nele: injete
a forma proibida de propósito, confirme que falha, e desfaça. Duas vezes,
neste projeto, o teste passava por engano — uma vez por casar prefixo em
vez de nome de coluna, outra por ler o fonte como texto e acusar os
próprios comentários.

---

## Padrões de código adotados

Não são armadilhas: são as decisões que sobraram depois delas. Quem
for estender a biblioteca deve seguir estas, não reinventá-las.

**Só funções, com prefixo.** Biblioteca interna do ScriptCase não lida
bem com classes. Todas as internas usam `lwnfse_`; as públicas terminam
em `...NotaFiscalNacional`. Antes de criar uma função, verifique colisão
com outras bibliotecas do projeto — uma colisão de nome impede as duas de
coexistirem (foi o caso de `registrarNotaFiscalNacional`, renomeada).

**Nenhuma constante de configuração no código.** Tudo vem de tabela
(`apiDetalhe`), lido por `lwnfse_cfg($cfg, 'CHAVE', $padrao)`. Toda chave
nova nasce **desligada**, para instalação existente não mudar de
comportamento ao atualizar.

**A biblioteca não conhece as tabelas do sistema.** Conhece um contrato
de colunas: uma view de leitura (`notafiscal_vw`) e um objeto de escrita
(`notafiscal`). Sistema com schema diferente entra criando views, sem
tocar na biblioteca. Alias de coluna não quebra a atualizabilidade da
view no MySQL; subquery no SELECT sim — e custa caro (medido: 792 ms
contra 29 ms num lote de 500).

**SQL sempre montada em variável antes da macro.** Consequência do item
1b, mas vale como padrão mesmo onde não há vírgula.

**Datas do sistema calculadas no PHP, não com `NOW()`.** Com
`LWNFSE_TIMEZONE` setado, `lwnfse_agora()` devolve literal com
`DateTimeZone` explícito. Não depende de `SET time_zone` na sessão nem de
`date_default_timezone_set` — a blank de webhook é chamada por servidor e
pode não passar pelo bootstrap. **Exceção:** `nfslwocorridoem` fica em
UTC, porque é comparada com o `ocorridoEm` dos eventos seguintes.

**Toda chamada externa com guarda de retorno nulo.** `preg_replace`
devolve `null` em erro; `json_decode` devolve `null`; a macro não devolve
nada. Nenhum desses valores deve seguir adiante sem teste.

**Segurança, sem exceção:**
- Token nunca em log, tela ou mensagem de erro — inclusive nos caminhos de erro
- TLS sempre verificado; `CURLOPT_FOLLOWLOCATION = false`, para o token não ir para outro endereço num redirect
- Token de webhook comparado com `hash_equals` (tempo constante)
- Token ausente ou diferente → 401 **sem processar**, nunca 2xx

**Idempotência antes de trava local.** A proteção contra nota duplicada é
a chave `idOperacao` enviada à API, não um semáforo no banco. Os guards
locais evitam tráfego; não são atômicos e dois cliques simultâneos passam
pelos dois.

**Código de aplicação autossuficiente.** Botão e blank não dependem de
função nova da biblioteca (item 4). Quando isso duplica lógica, um teste
executa as duas implementações e compara o resultado caso a caso.

**Depuração que não depende de nada.** `lwnfse_debug(true)` liga um log
por `echo`/`print_r` próprios, sem usar helper do projeto — porque na
hora de depurar o helper pode ser exatamente o que está faltando.

---

## Checklist antes de entregar código ScriptCase

- [ ] Nenhuma variável com nome de campo da aplicação
- [ ] `sc_exec_sql` em comando próprio, um argumento, variável simples
- [ ] Nenhum retorno de macro aproveitado
- [ ] Nenhum `?>` em comentário `//`
- [ ] Nenhuma introspecção decidindo fluxo
- [ ] Código de aplicação não depende de função nova da biblioteca
- [ ] Blank binária: `display_errors` off, buffers limpos, cabeçalho e rodapé desligados
- [ ] Blank de webhook: "Usa segurança" = NÃO
- [ ] `curl_setopt` individual, constantes como argumento
- [ ] `preg_replace` com guarda de `null`
- [ ] Aplicações regeneradas após alterar a biblioteca

---

## O que não é armadilha

Para não evitar coisas que funcionam:

- `sc_exec_sql` funciona normalmente em bibliotecas internas — o problema
  nunca foi o contexto, foi a forma da chamada
- Funções próprias que encapsulam macros funcionam
- Classes funcionam em PHP, mas **biblioteca interna não lida bem com
  elas** — use só funções, com prefixo para evitar colisão de nome
- Acentuação em string funciona; em nome de arquivo servido por header,
  use `filename*=UTF-8''` com `rawurlencode` e um `filename=` ASCII junto

---

## Avisos do verificador

Resultado do kit 1.1.0 com as colunas do DDL: **0 ERRO e 3 AVISOS**. Cada
aviso restante está justificado abaixo; nenhum foi silenciado no
verificador.

| Aviso | Onde | Decisão | Motivo |
|---|---|---|---|
| `function_exists('lwb_erro_http')` sobre função do projeto | `aplicacoes/botoes-e-aplicacoes.php`, BLOCO 4 (`lwnfse_danfe_pdf_blank`) | Justificado | O teste não decide fluxo de negócio: só evita redeclarar a função auxiliar que o próprio bloco define logo abaixo. A blank roda o bloco uma vez por requisição, então a resposta de `function_exists` não muda o resultado: se mentir (`false`), a função é declarada uma vez, como sem a guarda. A função é da aplicação, não da biblioteca interna, onde o item 5 foi observado |
| `function_exists('lwb_erro_http')` sobre função do projeto | `aplicacoes/botoes-e-aplicacoes.php`, BLOCO 5 (`lwnfse_xml_blank`) | Justificado | O mesmo do BLOCO 4 |
| `function_exists('lwb_responder')` sobre função do projeto | `aplicacoes/botoes-e-aplicacoes.php`, BLOCO 6 (`lwnfse_webhook_blank`) | Justificado | O mesmo do BLOCO 4, para a função que encerra a resposta do webhook |

Corrigidos na primeira versão do kit:

- As 12 chamadas a `preg_replace()` sem guarda dos BLOCOS 4 e 5 passaram a
  usar `lwnfse_preg()`, que devolve o texto original quando o padrão falha
  (item 11).
- A variável `$apiId` de `lwnfse_carregar_config()` tinha o nome da coluna
  `apiid` da tabela `api` (item 2) e virou `$lwapiId`. O verificador só a
  acusa com os nomes de coluna do DDL; com `--prefixos=nfs,pes,emp` ela
  passava.
