<?php

namespace App\Services\Consultas\Cib;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CIB do imóvel (Cadastro Imobiliário Brasileiro, o "CPF do imóvel") pela tela da Receita "Consultar e
 * Gerir Imóveis", no Chrome próprio do CIB no rpa-1.
 *
 * A tela só responde com sessão gov.br e um Bearer que vive na memória da aba, então este serviço não
 * fala HTTP: deixa um pedido em arquivo no storage compartilhado e o
 * `docker/rpa/ferramentas/cib-atendente.mjs` consulta DENTRO da aba logada. Mesmo molde do
 * `MteCertidaoService`, com uma diferença: lá a sessão EXPIRADA tira o atendente do ar; aqui ela é o
 * repouso, porque o atendente loga (hCaptcha pelo 2Captcha + certificado) quando chega pedido.
 * Doc: docs/provedores/receita-federal/cib.md.
 */
class CibConsultaService
{
    private const RAIZ = 'rpa/cib';

    /** O atendente grava batimento a cada 30 s; 90 s sem batimento = ele parou. */
    private const BATIMENTO_MAX_SEGUNDOS = 90;

    /**
     * @param  array{cib?: ?string, municipio?: ?string, uf?: ?string, inscricao?: ?string}  $alvo
     * @return array{status: string, imovel?: array<string, mixed>, municipio_ibge?: ?int, mensagem: ?string}
     *                                                                                                        `status`: sucesso · nao_encontrado · cidade_sem_cib · indisponivel · erro
     */
    public function consultar(array $alvo, int $esperaSegundos = 150): array
    {
        if (! $this->atendenteVivo()) {
            return ['status' => 'indisponivel', 'mensagem' => 'O atendente do CIB está parado.'];
        }

        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ."/pedidos/{$id}.json";
        $resposta = self::RAIZ."/respostas/{$id}.json";

        // Escrita atômica: o atendente só enxerga `*.json`, então o `.tmp` nunca é lido pela metade.
        $disco->put("{$pedido}.tmp", json_encode($this->pedidoPara($id, $alvo)));
        $disco->move("{$pedido}.tmp", $pedido);

        $limite = microtime(true) + $esperaSegundos;
        while (microtime(true) < $limite) {
            if ($disco->exists($resposta)) {
                $dados = (array) json_decode((string) $disco->get($resposta), true);
                $disco->delete($resposta);

                return [
                    'status' => (string) ($dados['status'] ?? 'erro'),
                    'imovel' => is_array($dados['imovel'] ?? null) ? $dados['imovel'] : null,
                    'municipio_ibge' => isset($dados['municipio_ibge']) ? (int) $dados['municipio_ibge'] : null,
                    'mensagem' => isset($dados['mensagem']) ? (string) $dados['mensagem'] : null,
                ];
            }
            $this->aguardar();
        }

        // Desistiu: tira o pedido da fila para o atendente não consultar por ninguém.
        $disco->delete($pedido);

        return ['status' => 'erro', 'mensagem' => 'A Receita não respondeu a tempo.'];
    }

    /**
     * O pedido no formato do atendente: só o CIB quando há CIB válido; senão cidade, UF e inscrição.
     *
     * @return array<string, string>
     */
    public function pedidoPara(string $id, array $alvo): array
    {
        $base = ['id' => $id, 'criado_em' => now()->toIso8601String()];
        $cib = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($alvo['cib'] ?? '')));
        if (strlen($cib) === 8) {
            return $base + ['cib' => $cib];
        }

        return $base + [
            'municipio' => trim((string) preg_replace('/\s+/', ' ', (string) ($alvo['municipio'] ?? ''))),
            'uf' => strtoupper(trim((string) ($alvo['uf'] ?? ''))),
            'inscricao' => trim((string) ($alvo['inscricao'] ?? '')),
        ];
    }

    public function atendenteVivo(): bool
    {
        $disco = Storage::disk('local');
        $arquivo = self::RAIZ.'/status.json';
        if (! $disco->exists($arquivo)) {
            return false;
        }
        $ts = ((array) json_decode((string) $disco->get($arquivo), true))['ts'] ?? null;

        return is_string($ts) && Carbon::parse($ts)->diffInSeconds(now(), true) <= self::BATIMENTO_MAX_SEGUNDOS;
    }

    /** Intervalo do polling; separado para o teste fazer o papel do atendente. */
    protected function aguardar(): void
    {
        usleep(250_000);
    }
}
