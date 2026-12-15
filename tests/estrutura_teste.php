<?php
// T1/T7/T11 — Estrutura do repositório, licença, template de PR e README.

function teste_estrutura_do_repositorio()
{
    foreach (array('README.md', 'LICENSE', 'MANIFESTO.md', 'CHANGELOG.md', 'RESTRICOES-SCRIPTCASE.md',
        'banco/lwnfse_core.sql', 'biblioteca/lwNFSE_core.php', 'aplicacoes/botoes-e-aplicacoes.php',
        'docs/estrutura-das-aplicacoes.md', 'tools/scriptcase_lint.php', 'tools/colunas_do_ddl.php',
        'tools/vigiar_contrato.php', 'tools/campos_do_contrato.php', 'docs/migracao.md', 'banco/migracao-1.1.0.sql',
        'tests/executar.php', '.github/workflows/pr.yml',
        '.github/workflows/vigilancia-contrato.yml', '.github/pull_request_template.md', '.gitignore') as $arquivo) {
        confere(is_file(raiz_do_kit() . '/' . $arquivo), "falta $arquivo");
    }
    foreach (arquivos_do_kit() as $arquivo) {
        confere(preg_match('/\.(zip|rar|7z|tar|gz)$/i', $arquivo) === 0, "arquivo compactado no repositório: $arquivo");
    }
    confere(preg_match('/^\*\.zip$/m', ler_do_kit('.gitignore')) === 1, '.gitignore sem *.zip');
}

function teste_licenca_mit()
{
    $licenca = ler_do_kit('LICENSE');
    confere(strpos($licenca, 'MIT License') === 0, 'LICENSE não é MIT');
    confere(preg_match('/Copyright \(c\) \d{4} \S/', $licenca) === 1, 'LICENSE sem titular');
}

function teste_template_de_pr_com_os_dois_checklists()
{
    $template = ler_do_kit('.github/pull_request_template.md');
    confere(stripos($template, 'conteúdo público') !== false, 'template sem o checklist de conteúdo público');
    confere(stripos($template, 'armadilhas') !== false, 'template sem o checklist das armadilhas');
    $restricoes = ler_do_kit('RESTRICOES-SCRIPTCASE.md');
    preg_match('/## Checklist antes de entregar código ScriptCase\s*\n(.*?)\n---/s', $restricoes, $secao);
    confere(isset($secao[1]), 'RESTRICOES-SCRIPTCASE.md sem o checklist');
    preg_match_all('/^- \[ \] (.+)$/m', $secao[1], $itens);
    confere(count($itens[1]) >= 10, 'checklist das armadilhas incompleto');
    foreach ($itens[1] as $item) {
        confere(strpos($template, $item) !== false, "template de PR sem o item: $item");
    }
}

function teste_readme()
{
    $readme = ler_do_kit('README.md');
    foreach (array('ScriptCase v10', 'PHP 8.2', '## Instalação', '## Atualização', 'Regenere todas as aplicações',
        'Watch', 'Releases', 'https://docs.nfse.lideraweb.com', 'pre-release', 'php tests/executar.php',
        'scriptcase_lint.php --auto-teste') as $trecho) {
        confere(stripos($readme, $trecho) !== false, "README sem: $trecho");
    }
}

// T10/T11 — DDL 1.1.0: as colunas novas e os alias do intermediário, todos
// opcionais, e a conferência 10.5. O documento de estrutura cita cada um.
function teste_estrutura_ddl_colunas_novas_e_alias()
{
    require_once dirname(__DIR__) . '/tools/colunas_do_ddl.php';
    $ddl = ler_do_kit('banco/lwnfse_core.sql');
    $colunas = colunas_do_ddl($ddl);
    confere_igual(31, count(fixture_colunas_novas()), 'colunas novas da nota');
    confere_igual(11, count(fixture_alias_novos()), 'alias do intermediário');
    foreach (array_merge(fixture_colunas_novas(), fixture_alias_novos()) as $nome) {
        confere(in_array($nome, $colunas, true), "colunas_do_ddl() não conhece $nome");
    }
    foreach (fixture_colunas_novas() as $coluna) {
        confere(preg_match('/^\s*`' . $coluna . '`\s+[A-Z]+(\(\d+(,\d+)?\))?\s+NULL\s+COMMENT\s+\'[^\']*\',?\s*$/m', $ddl) === 1,
            "$coluna deve ser NULL, sem DEFAULT e com COMMENT");
    }
    confere(strpos($ddl, 'CONSTRAINT `fk_nfs_itm` FOREIGN KEY (`nfs_itmpesid`) REFERENCES `pessoa` (`pesid`)') !== false, 'FK do intermediário');
    confere(strpos($ddl, 'KEY `idx_nfs_itm`    (`nfs_itmpesid`)') !== false, 'índice do intermediário');
    confere(strpos($ddl, 'LEFT JOIN `pessoa` i ON nf.`nfs_itmpesid` = i.`pesid`') !== false, 'LEFT JOIN do intermediário');
    confere(strpos($ddl, '-- 10.5 ') !== false, 'conferência 10.5');
    preg_match('/-- 10\.5 .*?COLUMN_NAME IN \((.*?)\)/s', $ddl, $m);
    preg_match_all("/'([a-z_]+)'/", $m[1], $lista);
    $opcionais = array_values(array_diff(array_merge(fixture_colunas_novas(), fixture_alias_novos()), array('nfs_itmpesid')));
    sort($opcionais);
    $naConferencia = $lista[1];
    sort($naConferencia);
    confere_igual($opcionais, $naConferencia, 'conferência 10.5 lista as 41 colunas opcionais');
    confere(strpos($ddl, 'Tem de devolver 32.') !== false, 'conferência 10.3 continua com 32');
}

// As conferências que leem information_schema não podem depender do banco
// selecionado: no phpMyAdmin, a consulta que cita information_schema no FROM
// principal roda nesse contexto, DATABASE() devolve information_schema e a
// contagem dá 0. Cada uma lê information_schema por subconsulta no FROM e
// mostra o banco numa coluna.
function teste_estrutura_conferencias_sem_banco_selecionado()
{
    $secoes = array(
        'banco/lwnfse_core.sql' => '-- 10. CONFERÊNCIAS',
        'banco/migracao-1.1.0.sql' => '-- 6. CONFERÊNCIAS',
    );
    foreach ($secoes as $arquivo => $titulo) {
        $sql = ler_do_kit($arquivo);
        $inicio = strpos($sql, $titulo);
        confere($inicio !== false, "$arquivo sem a seção de conferências");
        $secao = preg_replace('/^\s*--.*$/m', '', substr($sql, $inicio));
        confere(stripos($secao, 'DATABASE()') === false, "$arquivo: conferência com DATABASE()");
        $lendo = 0;
        foreach (explode(';', $secao) as $consulta) {
            if (stripos($consulta, 'information_schema') === false) {
                continue;
            }
            $lendo++;
            confere(preg_match('/^\s*SELECT\s+banco,[^()]*\bFROM\s*\(\s*SELECT\s+TABLE_SCHEMA\s+AS\s+banco\b/i', $consulta) === 1,
                "$arquivo: information_schema fora de subconsulta no FROM ou sem a coluna banco:\n" . trim($consulta));
        }
        confere_igual($arquivo === 'banco/lwnfse_core.sql' ? 3 : 2, $lendo, "$arquivo: conferências que leem information_schema");
    }
}

function teste_estrutura_documento_cita_cada_coluna_nova()
{
    $doc = ler_do_kit('docs/estrutura-das-aplicacoes.md');
    $mapa = lwnfse_mapa_campos();
    $nomes = array_merge(fixture_colunas_novas(), fixture_alias_novos());
    foreach ($mapa as $campo => $def) {
        if ($def['leitura'] !== 'base') {
            $nomes = array_merge($nomes, $def['colunas']);
        }
    }
    foreach (array_unique($nomes) as $nome) {
        confere(strpos($doc, '`' . $nome . '`') !== false, "docs/estrutura-das-aplicacoes.md não cita $nome");
    }
    confere(strpos($doc, '## 8. Campos da nota por coluna') !== false, 'seção 8 do documento');
}

// T12 — Guia de migração: as nove seções, as três origens, antes e depois,
// a volta; o título leva à versão do manifesto; o script de banco igual ao
// DDL nas colunas, na view e nas chaves.
function teste_estrutura_guia_de_migracao()
{
    $guia = ler_do_kit('docs/migracao.md');
    confere(preg_match('/^# Guia de migração para o kit (\S+)\s*$/m', $guia, $titulo) === 1, 'guia sem o título');
    confere_igual(manifesto('versao-kit'), $titulo[1], 'versão do título do guia de migração');
    foreach (array('## 1. Antes de começar', '## 2. Banco de dados', '## 3. Troca da biblioteca',
        '## 4. Botões e aplicações', '## 5. Blank do webhook', '## 6. Formulário da nota',
        '## 7. Regeração de todas as aplicações', '## 8. Conferência depois da migração',
        '## 9. Volta à versão anterior') as $secao) {
        confere(strpos($guia, $secao) !== false, "guia sem a seção: $secao");
    }
    foreach (array('2026-11-03.1', '2026-11-16.1-core', 'kit-1.0.0-core', 'kit-1.1.0-core', 'Antes:', 'Depois:',
        'lwnfse_debug(true)', 'NULL', 'nfslwocorridoem', 'banco/migracao-1.1.0.sql', 'LEFT JOIN', 'v0.15.0',
        'kit-1.2.0-core', 'LWNFSE_EXIGIR_TOMADOR_ENDERECO', 'LWNFSE_EXIGIR_NBS') as $trecho) {
        confere(strpos($guia, $trecho) !== false, "guia sem: $trecho");
    }
    foreach (fixture_colunas_novas() as $coluna) {
        confere(strpos($guia, 'DROP COLUMN `' . $coluna . '`') !== false, "volta sem remover $coluna");
    }
    confere(strpos(ler_do_kit('README.md'), '(docs/migracao.md)') !== false, 'README aponta para o guia');
}

function teste_estrutura_script_de_migracao_igual_ao_ddl()
{
    $ddl = ler_do_kit('banco/lwnfse_core.sql');
    $migracao = ler_do_kit('banco/migracao-1.1.0.sql');
    foreach (fixture_colunas_novas() as $coluna) {
        confere(preg_match('/^\s*`' . $coluna . '`\s+(.+?),?\s*$/m', $ddl, $d) === 1, "$coluna no DDL");
        $definicao = str_replace("'", "''", rtrim($d[1], ','));
        confere(strpos($migracao, "ADD COLUMN `$coluna` $definicao'") !== false, "migração de $coluna diferente do DDL");
        confere(strpos($migracao, "COLUMN_NAME = '$coluna'") !== false, "migração de $coluna sem a guarda de coluna existente");
    }
    confere(strpos($migracao, "ADD COLUMN `nfslwocorridoem` CHAR(26) NULL") !== false, 'nfslwocorridoem criada se faltar');
    $inicio = strpos($ddl, 'CREATE OR REPLACE VIEW');
    $view = substr($ddl, $inicio, strpos($ddl, ';', $inicio) - $inicio + 1);
    confere(strpos($migracao, $view) !== false, 'view da migração diferente da do DDL');
    confere(preg_match('/INSERT IGNORE INTO `apiDetalhe`/', $migracao) === 1, 'chaves com INSERT IGNORE');
    preg_match_all("/\(5, '(LWNFSE_[A-Z_]+)'/", substr($migracao, strpos($migracao, 'INSERT IGNORE')), $chaves);
    confere_igual(array_keys(fixture_cfg_chaves_novas_desligadas()), $chaves[1], 'chaves da apiDetalhe da migração');
    confere(stripos($migracao, 'DROP ') === false && stripos($migracao, 'MODIFY') === false
        && stripos($migracao, 'UPDATE ') === false && stripos($migracao, 'DELETE') === false, 'migração não apaga nem altera dado existente');
}
