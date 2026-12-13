<?php
// T4 — A chave de acesso tem 50 posições alfanuméricas
// ([0-9]{9}[0-9A-Z]{14}[0-9]{22}[0-9A-Z]{4}[0-9]): a biblioteca a lê da API
// e a grava em nfschave sem truncar nem filtrar letras.

function chave_gravada($chave)
{
    $campos = lwnfse_campos_da_nota(array('status' => 'autorizada', 'id' => 'b2d4f6a8-1c3e-4a5b-8c7d-9e0f1a2b3c4d',
        'numeroNfse' => '123', 'chaveAcesso' => $chave), fixture_cfg_base());
    confere_igual($chave, $campos['chave'], 'chave lida da API');
    dubles_limpar();
    lwnfse_gravar_resultado(101, $campos);
    $sql = implode("\n", $GLOBALS['dubles_sql']);
    confere(strpos($sql, "nfschave = '" . $chave . "'") !== false, 'chave gravada inteira em nfschave: ' . $sql);
}

function teste_chave_so_com_digitos()
{
    chave_gravada('31062002211222333000181000000000012326110000001234');
}

function teste_chave_alfanumerica()
{
    $chave = '310620022ABCDEFGHIJKLMN0000000000123261100000K7QZ4';
    confere_igual(50, strlen($chave), 'fixture da chave');
    confere(preg_match('/^[0-9]{9}[0-9A-Z]{14}[0-9]{22}[0-9A-Z]{4}[0-9]$/', $chave) === 1, 'fixture fora do formato');
    chave_gravada($chave);
}

function teste_ddl_comporta_a_chave()
{
    $ddl = ler_do_kit('banco/lwnfse_core.sql');
    confere(preg_match('/`nfschave`\s+VARCHAR\((\d+)\)[^\n]*alfanumeric/i', $ddl, $m) === 1,
        'nfschave descrita como alfanumérica');
    confere((int) $m[1] >= 50, 'nfschave comporta 50 posições');
    confere(preg_match('/chave[^\n]{0,40}50 d[ií]gitos/i', $ddl . ler_do_kit('biblioteca/lwNFSE_core.php')) === 0,
        'chave descrita como 50 dígitos');
}
