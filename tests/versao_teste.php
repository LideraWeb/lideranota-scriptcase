<?php
// T6/T7 — Uma única versão do kit: a do MANIFESTO.md. Toda peça a cita, e
// nenhuma cita outra. Versões da API levam "v" (v0.15.0) e não entram aqui.

function versao_pecas()
{
    return array(
        'banco/lwnfse_core.sql',
        'biblioteca/lwNFSE_core.php',
        'aplicacoes/botoes-e-aplicacoes.php',
        'docs/estrutura-das-aplicacoes.md',
        'RESTRICOES-SCRIPTCASE.md',
        'README.md',
    );
}

// Números X.Y.Z sem "v" antes, fora de endereço IP, de número maior e de
// CPF/CNPJ formatado (seguido de / ou - e dígito). O nome do script de
// banco (banco/migracao-X.Y.Z.sql) é nome de arquivo, não citação de
// versão: o script fica fora da lista de peças e pode ser o de uma versão
// anterior quando a versão nova não muda o esquema.
function versao_citadas($texto)
{
    $texto = preg_replace('/\bmigracao-\d+\.\d+\.\d+\.sql\b/', 'migracao-X.sql', $texto);
    preg_match_all('/(?<![\w.])(\d+\.\d+\.\d+)(?![\w.]*\d)(?![\/\-]\d)/', $texto, $m);
    return array_values(array_unique($m[1]));
}

function teste_versao_coerente_em_todas_as_pecas()
{
    $versao = manifesto('versao-kit');
    confere(preg_match('/^\d+\.\d+\.\d+$/', $versao) === 1, 'versao-kit fora do formato X.Y.Z');
    confere_igual('kit-' . $versao . '-core', lwnfse_versao(), 'lwnfse_versao()');
    foreach (versao_pecas() as $peca) {
        $citadas = versao_citadas(ler_do_kit($peca));
        confere(in_array($versao, $citadas, true), "$peca não cita a versão $versao");
        confere_igual(array($versao), $citadas, "$peca cita versão diferente da do manifesto");
    }
}

function teste_versao_no_cabecalho_de_cada_peca()
{
    $versao = manifesto('versao-kit');
    foreach (versao_pecas() as $peca) {
        $cabecalho = implode("\n", array_slice(preg_split('/\R/', ler_do_kit($peca)), 0, 12));
        confere(strpos($cabecalho, $versao) !== false, "cabeçalho de $peca sem a versão $versao");
    }
}

function teste_versao_no_changelog()
{
    $versao = manifesto('versao-kit');
    $changelog = ler_do_kit('CHANGELOG.md');
    confere(preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $m) === 1, 'CHANGELOG.md sem entrada de versão');
    confere_igual($versao, $m[1], 'entrada mais recente do CHANGELOG.md');
    $partes = preg_split('/^## \[/m', $changelog);
    confere_igual(array($versao), versao_citadas($partes[1]), 'entrada mais recente do CHANGELOG.md cita outra versão');
    // A primeira linha da entrada repete a compatibilidade do manifesto.
    $compatibilidade = 'Exige a API LideraNota `' . manifesto('api-minima') . '` ou superior (máxima testada: `'
        . manifesto('api-maxima-testada') . '`).';
    confere(strpos($partes[1], $compatibilidade) !== false,
        'entrada mais recente do CHANGELOG.md com API mínima ou máxima testada diferente do manifesto');
}

function teste_manifesto_compatibilidade()
{
    confere(preg_match('/^v\d+\.\d+\.\d+$/', manifesto('api-minima')) === 1, 'api-minima fora do formato vX.Y.Z');
    confere(preg_match('/^v\d+\.\d+\.\d+$/', manifesto('api-maxima-testada')) === 1, 'api-maxima-testada fora do formato vX.Y.Z');
    confere_igual('v0.15.0', manifesto('api-minima'), 'API mínima da 1.x');
    $min = vigiar_versao(manifesto('api-minima'));
    $max = vigiar_versao(manifesto('api-maxima-testada'));
    confere(vigiar_comparar($min, $max) <= 0, 'máxima testada abaixo da mínima');
    $texto = ler_do_kit('MANIFESTO.md');
    foreach (versao_pecas() as $peca) {
        if ($peca !== 'README.md') {
            confere(strpos($texto, $peca) !== false, "MANIFESTO.md não lista a peça $peca");
        }
    }
    foreach (array('major', 'minor', 'patch') as $regra) {
        confere(stripos($texto, $regra) !== false, "MANIFESTO.md sem a regra de $regra");
    }
}

// O guia de migração e o script de banco citam várias versões de
// propósito e ficam fora da lista de peças.
function teste_versao_guia_e_migracao_fora_das_pecas()
{
    foreach (array('docs/migracao.md', 'banco/migracao-1.1.0.sql') as $arquivo) {
        confere(!in_array($arquivo, versao_pecas(), true), "$arquivo não é peça");
        confere(is_file(raiz_do_kit() . '/' . $arquivo), "falta $arquivo");
    }
}

// O nome do script de banco não conta como versão citada; a mesma versão
// fora do nome do arquivo conta.
function teste_versao_nome_do_script_de_banco_nao_e_citacao()
{
    confere_igual(array(), versao_citadas('use banco/migracao-1.1.0.sql conforme o guia'), 'nome do script');
    confere_igual(array('1.1.0'), versao_citadas('kit 1.1.0 e banco/migracao-1.1.0.sql'), 'versão fora do nome');
}

// Mutação: uma peça com versão diferente da do manifesto reprova.
function teste_versao_mutacao_reprova()
{
    $versao = manifesto('versao-kit');
    $partes = explode('.', $versao);
    $partes[2] = (string) ((int) $partes[2] + 1);
    $outra = implode('.', $partes);
    foreach (versao_pecas() as $peca) {
        $mutado = preg_replace('/' . preg_quote($versao, '/') . '/', $outra, ler_do_kit($peca), 1);
        confere(versao_citadas($mutado) !== array($versao), "$peca com $outra deveria reprovar");
    }
}
