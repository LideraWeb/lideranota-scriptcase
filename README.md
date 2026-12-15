# Kit de integração ScriptCase — LideraNota

> **Pré-lançamento.** A versão **1.2.0** do kit exige a API LideraNota
> `v0.15.0`, que ainda não está em produção. Enquanto isso, a Release da
> 1.2.0 é publicada como *pre-release* e **não deve ser usada em
> produção**. Quando a produção chegar à `v0.15.0`, a Release passa a
> estável e este aviso sai.

Kit para emitir, acompanhar, cancelar e entregar NFS-e Nacional pela API
LideraNota a partir de um sistema feito em ScriptCase. Traz o banco de
dados, a biblioteca interna, o código dos botões e das aplicações, a
estrutura das aplicações e as restrições do ScriptCase que o código
respeita.

Documentação da API: [portal do desenvolvedor LideraNota](https://docs.nfse.lideraweb.com).

Versão do kit e compatibilidade com a API: [`MANIFESTO.md`](MANIFESTO.md).
Mudanças de cada versão: [`CHANGELOG.md`](CHANGELOG.md).

## Conteúdo

| Caminho | O que é |
|---|---|
| `banco/lwnfse_core.sql` | DDL do banco (MySQL 5.7+ ou MariaDB 10.3+), com a configuração inicial |
| `banco/migracao-1.1.0.sql` | Script que leva um banco existente ao esquema desta versão |
| `biblioteca/lwNFSE_core.php` | Biblioteca interna do projeto ScriptCase |
| `aplicacoes/botoes-e-aplicacoes.php` | Código dos botões e das aplicações blank, para copiar e colar |
| `docs/estrutura-das-aplicacoes.md` | Aplicações do projeto, fluxo, ordem de implantação e campos da nota por coluna |
| `docs/migracao.md` | Guia de migração de uma instalação existente para esta versão |
| `RESTRICOES-SCRIPTCASE.md` | Armadilhas do ScriptCase e checklist antes de entregar código |
| `tools/` | Verificador das armadilhas, extração das colunas do DDL e dos campos do contrato |
| `tests/` | Testes do kit (PHP puro) |

A partir da Release `v1.2.0`, o projeto ScriptCase exportado é anexado a
cada [Release](../../releases), com a versão no nome do arquivo
(`lideranota-scriptcase-<versão>.zip`), e nunca guardado no repositório.
As versões anteriores ficaram só como tag, sem Release e sem `.zip`.

## Requisitos

- **ScriptCase v10** com **PHP 8.2**: as versões em que as armadilhas do
  `RESTRICOES-SCRIPTCASE.md` foram observadas e o kit foi conferido.
- Extensões PHP `curl` e `json`.
- MySQL 5.7+ ou MariaDB 10.3+.
- Acesso à API LideraNota `v0.15.0` ou superior, com o token do seu ambiente.

## Instalação

1. Crie o banco com `banco/lwnfse_core.sql`. Num sistema que já existe,
   veja a seção "Como a biblioteca enxerga este banco" no início do
   arquivo: basta expor as views de leitura e escrita. No fim, o DDL roda
   as conferências da seção 10; as que leem a estrutura do banco mostram
   o banco na coluna `banco` (confira a linha do seu banco) e dão o mesmo
   resultado no cliente `mysql` e no phpMyAdmin.
2. Importe o projeto ScriptCase (o `.zip` da Release) e anexe
   `biblioteca/lwNFSE_core.php` em *Programação > Bibliotecas >
   Bibliotecas do projeto*.
3. Preencha a tabela `empresa` e os parâmetros da `apiDetalhe`, começando
   pelo ambiente `homologacao`. Nunca grave token em arquivo versionado.
4. Gere as aplicações e confira, em cada uma, que `lwnfse_versao()` devolve
   `kit-1.2.0-core`.
5. Siga a "Ordem de implantação" de `docs/estrutura-das-aplicacoes.md`.

## Atualização

**Quem já usa a biblioteca ou o kit:** siga o guia de migração,
[`docs/migracao.md`](docs/migracao.md). Ele cobre o banco, a troca da
biblioteca, cada botão e aplicação, o formulário da nota, a regeração, a
conferência depois da migração e a volta à versão anterior.

Em resumo:

1. Leia o `CHANGELOG.md` da versão nova e o `MANIFESTO.md` (API mínima).
2. Troque a biblioteca `lwNFSE_core.php` no projeto.
3. **Regenere todas as aplicações.** O ScriptCase congela uma cópia da
   biblioteca em cada aplicação gerada: sem regenerar, a aplicação continua
   rodando a versão antiga. Confira `lwnfse_versao()` em cada uma.
4. Aplique as chaves novas da `apiDetalhe` listadas no `CHANGELOG.md`. Toda
   chave nova nasce desligada: sem ligá-la, nada muda no envio.
5. Atualize os trechos de `aplicacoes/botoes-e-aplicacoes.php` que o
   `CHANGELOG.md` apontar.

Para levar o banco ao esquema desta versão, use `banco/migracao-1.1.0.sql`
conforme o guia: ele só acrescenta o que falta e nada muda no envio
enquanto as colunas novas estiverem vazias.

## Aviso de versões novas

No GitHub, use *Watch → Custom → Releases* neste repositório para receber
um aviso a cada versão nova do kit. O primeiro aviso é o da Release
`v1.2.0`, a primeira publicada; o aviso chega também para *pre-release*.
A passagem de uma Release de *pre-release* a estável aparece na própria
Release e neste README, sem garantia de aviso novo.

## Verificador e testes

Precisam só de PHP 8.2 de linha de comando, sem banco e sem rede:

```
php tools/scriptcase_lint.php --auto-teste
php tools/colunas_do_ddl.php banco/lwnfse_core.sql > colunas.txt
php tools/scriptcase_lint.php biblioteca/ aplicacoes/ --campos-arquivo=colunas.txt
php tests/executar.php
```

São os mesmos comandos que a CI roda em todo pull request. ERRO do
verificador ou teste falho reprova o pull request.

## Contribuição

Pull requests seguem o template do repositório, com o checklist das
armadilhas do ScriptCase e o de conteúdo público (nenhum token, nenhum dado
real de cliente ou de nota).

## Licença

[MIT](LICENSE).
