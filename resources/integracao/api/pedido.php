<?php

// Salve como oficialdata.php no seu projeto Laravel. Execute somente no backend.
// $consultar = require base_path('oficialdata.php');
// $consulta = $consultar((string) $pedido->id, config('services.oficialdata.token'), $dadosDaConsulta);
// Configure o token no servidor. O ID vem do pedido já existente no ERP, nunca do CPF/CNPJ.
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return function (string $pedidoId, string $token, ?array $dados = null): array {
    if ($pedidoId === '' || $token === '') {
        throw new RuntimeException('Informe o ID interno do pedido e o token.');
    }
    $endpoint = __ENDPOINT_JSON__;
    $dados ??= json_decode('__DADOS_PHP__', true, flags: JSON_THROW_ON_ERROR);
    $disco = Storage::disk('local');
    $disco->makeDirectory('integracao-oficialdata');
    $arquivo = $disco->path('integracao-oficialdata/'.hash('sha256', $endpoint.':'.$pedidoId).'.json');
    $trava = fopen($arquivo.'.lock', 'c');
    if ($trava === false || ! flock($trava, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Este pedido já está em andamento. Aguarde e repita.');
    }
    $salvar = function (array $pedido) use ($arquivo): void {
        $fd = fopen($arquivo.'.tmp', 'wb');
        if ($fd === false) {
            throw new RuntimeException('Não foi possível guardar o pedido.');
        }
        try {
            $json = json_encode($pedido, JSON_THROW_ON_ERROR);
            if (fwrite($fd, $json) !== strlen($json) || ! fsync($fd)) {
                throw new RuntimeException('Não foi possível guardar o pedido.');
            }
        } finally {
            fclose($fd);
        }
        if (! rename($arquivo.'.tmp', $arquivo)) {
            throw new RuntimeException('Não foi possível guardar o pedido.');
        }
    };
    try {
        $pedido = is_file($arquivo)
            ? json_decode(file_get_contents($arquivo), true, flags: JSON_THROW_ON_ERROR)
            : ['chave' => (string) Str::uuid(), 'criado_em' => time(), 'dados' => $dados, 'protocolo' => null];
        if ($pedido['dados'] !== $dados) {
            throw new RuntimeException('Este pedido já tem outros dados. Use outro ID para uma nova emissão.');
        }
        if (! $pedido['protocolo'] && time() - $pedido['criado_em'] >= __JANELA_SEGUNDOS__) {
            throw new RuntimeException('Prazo de repetição vencido. Confira o histórico antes de criar outro pedido.');
        }
        $salvar($pedido); // Guarda ANTES de enviar. Sem retry que crie outra chave.
        $http = Http::withToken($token)->acceptJson()->timeout(30);
        $resposta = $pedido['protocolo']
            ? $http->get(__BASE_JSON__.'/v1/consultas/'.rawurlencode($pedido['protocolo']))
            : $http->withHeaders(['Idempotency-Key' => $pedido['chave']])->post($endpoint, $pedido['dados']);
        // 409/429: aguarde Retry-After; timeout: repita depois com o MESMO pedidoId.
        $resposta->throw();
        $corpo = $resposta->json();
        if (! $pedido['protocolo']) {
            $protocolo = $corpo['data'][0]['protocolo'] ?? null;
            if (($corpo['code'] ?? null) !== 202 || ! $protocolo) {
                throw new RuntimeException(json_encode($corpo, JSON_THROW_ON_ERROR));
            }
            $pedido['protocolo'] = (string) $protocolo;
            $salvar($pedido);
        }

        // code 202: chame após intervalo_consulta_segundos; será GET. HTTP 200 exige ler code.
        return ['protocolo' => $pedido['protocolo'], 'resposta' => $corpo];
    } finally {
        flock($trava, LOCK_UN);
        fclose($trava);
    }
};
