# Manifesto do kit

Versão do kit e compatibilidade com a API LideraNota. O bloco abaixo é lido
por máquina (testes e vigilância do contrato): mantenha o formato
`chave: valor`, uma por linha.

```manifesto
versao-kit: 1.2.0
api-minima: v0.15.0
api-maxima-testada: v0.16.0
```

## Peças

Todas as peças citam a mesma versão do kit. A biblioteca a devolve em
`lwnfse_versao()`, no formato `kit-<versão>-core`.

| Peça | Arquivo | Como cita a versão |
|---|---|---|
| Banco de dados (DDL) | `banco/lwnfse_core.sql` | cabeçalho |
| Biblioteca interna | `biblioteca/lwNFSE_core.php` | cabeçalho e `lwnfse_versao()` = `kit-1.2.0-core` |
| Código dos botões e das aplicações | `aplicacoes/botoes-e-aplicacoes.php` | cabeçalho |
| Estrutura das aplicações | `docs/estrutura-das-aplicacoes.md` | cabeçalho |
| Restrições do ScriptCase | `RESTRICOES-SCRIPTCASE.md` | cabeçalho |
| Projeto ScriptCase exportado | `lideranota-scriptcase-<versão>.zip` anexado à Release | nome do arquivo e `lwnfse_versao()` das aplicações |

Ficam fora da lista de peças, porque citam mais de uma versão de
propósito: o guia de migração (`docs/migracao.md`) e o script de banco que
ele usa (`banco/migracao-1.1.0.sql`).

## Compatibilidade

| Versão do kit | API mínima | API máxima testada |
|---|---|---|
| 1.2.0 | v0.15.0 | v0.16.0 |
| 1.1.0 | v0.15.0 | v0.15.0 |
| 1.0.0 | v0.15.0 | v0.15.0 |

"Máxima testada" é a versão mais alta da API em que o kit foi conferido.
Ela só sobe depois de um ensaio de ponta a ponta com a versão nova. Uma
versão da API acima dela não significa incompatibilidade: significa que o
kit ainda não foi conferido nela. A vigilância do contrato abre uma issue
quando isso acontece.

Exceção: a `v0.16.0`, máxima testada da 1.2.0, foi conferida pelo contrato
e pelos testes do kit, sem ensaio de ponta a ponta.

Com a API abaixo de `v0.16.0`, notas que o kit deixou de recusar
localmente são recusadas pela API na hora, com a mensagem dela; a partir
dela, seguem para a Sefin e a autorização ou a rejeição chega pela
consulta e pelo webhook.

## Regras de versão

O kit segue versionamento semântico próprio, independente da versão da API:

- **major** (`2.0.0`): muda o DDL de forma incompatível ou exige
  reconfigurar o ScriptCase.
- **minor** (`1.1.0`): acompanha campo novo do contrato da API, sempre
  opcional e com a chave de configuração **desligada** por padrão (o padrão
  já adotado pela biblioteca: `lwnfse_cfg`, `apiDetalhe`). Também é minor
  retirar recusa local que a API deixou de aplicar e passar a recusar
  valor que o contrato não aceita e o kit corrigia em silêncio, com a
  seção "Mudança de comportamento" no `CHANGELOG.md`.
- **patch** (`1.0.1`): corrige armadilha ou defeito sem mudar contrato nem
  DDL.

A partir da 1.2.0, cada versão, inclusive patch, é publicada como Release
do repositório, com o projeto ScriptCase exportado anexado
(`lideranota-scriptcase-<versão>.zip`). A Release é *pre-release*
enquanto a produção da API estiver abaixo da `api-minima`. A 1.2.0 é
estável: a produção já atende à `api-minima` dela. As versões 1.0.0 e
1.1.0 ficaram só como tag, sem Release.
