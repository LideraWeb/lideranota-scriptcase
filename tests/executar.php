<?php
// Ponto de entrada dos testes do kit. Sai com 0 se todos passarem, 1 se
// algum falhar.
//
//   php tests/executar.php
//
// Qualquer warning, notice ou deprecation vira falha: a biblioteca não pode
// emitir aviso em nenhum caminho testado.

error_reporting(E_ALL);
ini_set('display_errors', '1');
set_error_handler(function ($nivel, $mensagem, $arquivo, $linha) {
    throw new ErrorException($mensagem, 0, $nivel, $arquivo, $linha);
});

require __DIR__ . '/suporte.php';
require dirname(__DIR__) . '/biblioteca/lwNFSE_core.php';
require __DIR__ . '/fixtures/notas.php';

$arquivos = glob(__DIR__ . '/*_teste.php');
sort($arquivos);
foreach ($arquivos as $arquivo) {
    require $arquivo;
}

$testes = array();
foreach (get_defined_functions()['user'] as $funcao) {
    if (strpos($funcao, 'teste_') === 0) {
        $testes[] = $funcao;
    }
}
sort($testes);

$falhas = 0;
foreach ($testes as $teste) {
    try {
        dubles_limpar();
        $teste();
        echo "  ok    $teste\n";
    } catch (Throwable $e) {
        $falhas++;
        echo "  FALHA $teste\n      " . $e->getMessage() . "\n";
        if (!($e instanceof FalhaDeTeste)) {
            echo '      em ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
        }
    }
}
echo "\n" . count($testes) . ' teste(s), ' . $falhas . " falha(s)\n";
exit($falhas === 0 ? 0 : 1);
