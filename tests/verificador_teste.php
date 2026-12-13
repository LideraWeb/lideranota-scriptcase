<?php
// T8 — O verificador passa no auto-teste e o kit não tem ERRO com as
// colunas do próprio DDL. Os avisos restantes estão justificados.

function teste_verificador_auto_teste()
{
    list($codigo, $saida) = executar_php(array('tools/scriptcase_lint.php', '--auto-teste', '--quiet'));
    confere_igual(0, $codigo, "auto-teste do verificador falhou:\n" . $saida);
    confere(strpos($saida, 'FALHAS: 0') !== false, 'auto-teste com falha');
}

function teste_verificador_sem_erro_com_colunas_do_ddl()
{
    require_once dirname(__DIR__) . '/tools/colunas_do_ddl.php';
    $colunas = colunas_do_ddl(ler_do_kit('banco/lwnfse_core.sql'));
    foreach (array('nfsid', 'apiid', 'nfschave', 'pesid', 'ctncodigo', 'empcnpj') as $esperada) {
        confere(in_array($esperada, $colunas, true), "coluna $esperada não extraída do DDL");
    }
    confere(!in_array('idx_nfs_emp', $colunas, true) && !in_array('fk_nfs_emp', $colunas, true), 'índice tratado como coluna');
    $arquivo = tempnam(sys_get_temp_dir(), 'colunas');
    file_put_contents($arquivo, implode("\n", $colunas) . "\n");
    list($codigo, $saida) = executar_php(array('tools/scriptcase_lint.php', 'biblioteca/', 'aplicacoes/',
        '--campos-arquivo=' . $arquivo));
    unlink($arquivo);
    confere_igual(0, $codigo, "verificador acusou ERRO:\n" . $saida);
    preg_match_all('/AVISO linha ~\d+\s+(\S+)/', $saida, $avisos);
    $restricoes = ler_do_kit('RESTRICOES-SCRIPTCASE.md');
    confere(strpos($restricoes, '## Avisos do verificador') !== false, 'RESTRICOES-SCRIPTCASE.md sem a seção de avisos');
    confere(preg_match('/\*\*0 ERRO e ' . count($avisos[1]) . ' AVISOS\*\*/', $restricoes) === 1,
        'contagem de avisos do RESTRICOES-SCRIPTCASE.md diferente da do verificador (' . count($avisos[1]) . ')');
    foreach ($avisos[1] as $aviso) {
        confere(strpos($restricoes, $aviso) !== false, "aviso sem justificativa: $aviso");
    }
}
