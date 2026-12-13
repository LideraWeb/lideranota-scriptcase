<?php
// T1/T7/T11 — Estrutura do repositório, licença, template de PR e README.

function teste_estrutura_do_repositorio()
{
    foreach (array('README.md', 'LICENSE', 'MANIFESTO.md', 'CHANGELOG.md', 'RESTRICOES-SCRIPTCASE.md',
        'banco/lwnfse_core.sql', 'biblioteca/lwNFSE_core.php', 'aplicacoes/botoes-e-aplicacoes.php',
        'docs/estrutura-das-aplicacoes.md', 'tools/scriptcase_lint.php', 'tools/colunas_do_ddl.php',
        'tools/vigiar_contrato.php', 'tests/executar.php', '.github/workflows/pr.yml',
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
