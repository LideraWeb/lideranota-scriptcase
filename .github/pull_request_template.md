## O que muda

<!-- Descreva a mudança e a versão da API que a motivou, se houver. -->

## Versão

- [ ] `MANIFESTO.md`, cabeçalhos das peças e `lwnfse_versao()` citam a mesma versão
- [ ] `CHANGELOG.md` tem a entrada desta versão

## Checklist de conteúdo público

- [ ] Nenhum token, senha, usuário ou conexão real (as chaves `LWNFSE_TOKEN_*` do DDL continuam vazias)
- [ ] Nenhum nome de cliente, CNPJ, CPF ou dado de nota real (só os exemplos fictícios do DDL)
- [ ] Nenhum endereço interno, servidor ou comando de administração da API
- [ ] Nenhuma menção a concorrente ou a sistema anterior
- [ ] Nenhum `.zip` ou projeto exportado commitado

## Checklist das armadilhas do ScriptCase (`RESTRICOES-SCRIPTCASE.md`)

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
- [ ] Verificador sem ERRO e cada AVISO corrigido ou justificado no `RESTRICOES-SCRIPTCASE.md`
