<?php

// Salve como oficialdata.php no backend Laravel. Configure o token no servidor.
// $consultar = require base_path('oficialdata.php');
// $pedido = $consultar(config('services.oficialdata.token'), $dados);
// Guarde $pedido['protocolo']; acompanhe com $consultar($token, null, $protocolo).
// Cada POST inicia uma nova consulta, mesmo com dados iguais.
// Resposta perdida: confira o histórico antes de reenviar; outro POST é outro pedido.
use Illuminate\Support\Facades\Http;

return function (string $token, ?array $dados = null, ?string $protocolo = null): array {
    if ($token === '') {
        throw new RuntimeException('Informe o token de acesso.');
    }
    $http = Http::withToken($token)->acceptJson()->timeout(30);
    if ($protocolo !== null) {
        if (! ctype_digit($protocolo)) {
            throw new RuntimeException('Informe o protocolo recebido.');
        }
        $resposta = $http->get(__BASE_JSON__.'/v1/consultas/'.rawurlencode($protocolo));
    } else {
        $dados ??= json_decode('__DADOS_PHP__', true, flags: JSON_THROW_ON_ERROR);
        $resposta = $http->post(__ENDPOINT_JSON__, $dados);
    }
    // Não repita POST automaticamente após timeout: o pedido pode ter sido aceito.
    $resposta->throw();
    $corpo = $resposta->json();
    if ($protocolo === null) {
        $protocolo = $corpo['data'][0]['protocolo'] ?? null;
        if (($corpo['code'] ?? null) !== 202 || ! $protocolo) {
            throw new RuntimeException(json_encode($corpo, JSON_THROW_ON_ERROR));
        }
    }

    // code 202: aguarde intervalo_consulta_segundos e faça GET; code 200/6xx: leia o resultado.
    return ['protocolo' => (string) $protocolo, 'resposta' => $corpo];
};
