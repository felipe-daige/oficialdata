<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoApi;

/** Exemplos de nova consulta com token e dados e acompanhamento do protocolo por GET. */
class ExemplosConsultaApi
{
    /** @return array<string, array{rotulo: string, codigo: string}> */
    public function para(EspecificacaoApi $spec, string $base): array
    {
        $json = fn ($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $dados = $json($spec->exemploRequisicao());
        $valores = [
            '__ENDPOINT_JSON__' => $json(rtrim($base, '/').$spec->caminho()),
            '__BASE_JSON__' => $json(rtrim($base, '/')),
            '__DADOS_JSON__' => $dados,
            '__DADOS_PHP__' => str_replace(['\\', "'"], ['\\\\', "\\'"], $dados),
        ];

        return [
            'node' => ['rotulo' => 'Node.js', 'codigo' => strtr(file_get_contents(resource_path('integracao/api/consulta.mjs')), $valores)],
            'php' => ['rotulo' => 'PHP/Laravel', 'codigo' => strtr(file_get_contents(resource_path('integracao/api/consulta.php')), $valores)],
        ];
    }

    /**
     * Os três passos de toda API (orçar, pedir, acompanhar) em cURL, Node.js e PHP (21/11/2026).
     *
     * É o que a página canônica de cada endpoint mostra num card abaixo de cada seção. O pedido
     * em Node e PHP continua sendo o arquivo de `para()`, que já traz o acompanhamento junto.
     *
     * 🔴 API sem porta ao cliente (`integravel() === false`) leva só o cURL: exemplo executável de
     * uma chamada que devolve 404 é convite ao erro (teste em `PortalApiTest`).
     *
     * @return array<string, array<string, array{rotulo: string, codigo: string}>>
     */
    public function passos(EspecificacaoApi $spec, string $base): array
    {
        $base = rtrim($base, '/');
        $versao = $spec->versao();
        $dados = $spec->exemploRequisicao();
        $orcamento = $base.'/'.$versao.'/orcamento/'.$spec->slug();
        $acompanhar = $base.'/'.$versao.'/consultas/';

        $passos = [
            'orcar' => ['curl' => ['rotulo' => 'cURL', 'codigo' => $this->curl('POST', $orcamento, $dados)]],
            'pedir' => ['curl' => ['rotulo' => 'cURL', 'codigo' => $this->curl($spec->metodo(), $base.$spec->caminho(), $dados)]],
            'acompanhar' => ['curl' => ['rotulo' => 'cURL', 'codigo' => 'curl '.$acompanhar."4713 \\\n  -H \"Authorization: Bearer SEU_TOKEN\""]],
        ];

        if (! $spec->integravel()) {
            return $passos;
        }

        $jsonNode = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $passos['orcar']['node'] = ['rotulo' => 'Node.js', 'codigo' => "const resposta = await fetch('{$orcamento}', {\n"
            ."  method: 'POST',\n"
            ."  headers: {\n    Authorization: 'Bearer ' + process.env.OFICIALDATA_TOKEN,\n    'Content-Type': 'application/json',\n  },\n"
            ."  body: JSON.stringify({$jsonNode}),\n});\n\n"
            ."const { data } = await resposta.json();\n"
            .'// Orçar não cobra. Confira data[0].disponivel e data[0].preco.total.'];
        $passos['orcar']['php'] = ['rotulo' => 'PHP/Laravel', 'codigo' => "\$orcamento = Http::withToken(env('OFICIALDATA_TOKEN'))\n"
            ."    ->post('{$orcamento}', ".$this->arrayPhp($dados, 1).");\n\n"
            ."\$total = \$orcamento->json('data.0.preco.total'); // orçar não cobra"];

        foreach ($this->para($spec, $base) as $linguagem => $exemplo) {
            $passos['pedir'][$linguagem] = $exemplo;
        }

        $passos['acompanhar']['node'] = ['rotulo' => 'Node.js', 'codigo' => "// O GET não cobra. Com code 202, aguarde intervalo_consulta_segundos e repita.\n"
            ."const resposta = await fetch('{$acompanhar}' + protocolo, {\n"
            ."  headers: { Authorization: 'Bearer ' + process.env.OFICIALDATA_TOKEN },\n});\n\n"
            .'const corpo = await resposta.json(); // 200 ou 6xx: resultado final'];
        $passos['acompanhar']['php'] = ['rotulo' => 'PHP/Laravel', 'codigo' => "// O GET não cobra. Com code 202, aguarde intervalo_consulta_segundos e repita.\n"
            ."\$corpo = Http::withToken(env('OFICIALDATA_TOKEN'))\n"
            ."    ->get('{$acompanhar}'.\$protocolo)\n"
            .'    ->json(); // 200 ou 6xx: resultado final'];

        return $passos;
    }

    /** @param array<string, mixed> $dados */
    private function curl(string $metodo, string $url, array $dados): string
    {
        $json = (string) json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $json = str_replace("\n", "\n  ", $json);

        return 'curl -X '.$metodo.' '.$url." \\\n"
            .'  -H "Authorization: Bearer SEU_TOKEN" \\'."\n"
            .'  -H "Content-Type: application/json" \\'."\n"
            ."  -d '".str_replace("'", "'\\''", $json)."'";
    }

    /** Array PHP curto, indentado como o resto do exemplo. */
    private function arrayPhp(mixed $valor, int $nivel): string
    {
        if (! is_array($valor)) {
            return match (true) {
                is_string($valor) => "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $valor)."'",
                is_bool($valor) => $valor ? 'true' : 'false',
                $valor === null => 'null',
                default => (string) $valor,
            };
        }

        if ($valor === []) {
            return '[]';
        }

        $recuo = str_repeat('    ', $nivel + 1);
        $lista = array_is_list($valor);
        $linhas = [];
        foreach ($valor as $chave => $item) {
            $linhas[] = $recuo.($lista ? '' : "'".$chave."' => ").$this->arrayPhp($item, $nivel + 1).',';
        }

        return "[\n".implode("\n", $linhas)."\n".str_repeat('    ', $nivel).']';
    }
}
