<?php

namespace App\Services\Consultas\Cib;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cadastro Imobiliário Brasileiro (CIB) pela tela da Receita "Consultar e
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
     * O identificador vem do job. Chamadas avulsas sem fila conservam o contrato síncrono.
     * O atendente renomeia o pedido para .atendendo e só apaga esse arquivo DEPOIS de responder.
     */
    public function consultar(array $alvo, int $esperaSegundos = 150): array
    {
        $emFila = isset($alvo['pedido_id']);
        $id = $emFila ? (string) $alvo['pedido_id'] : (string) Str::uuid();
        if (! Str::isUuid($id)) {
            throw new \InvalidArgumentException('Identificador inválido para o pedido do CIB.');
        }

        $disco = Storage::disk('local');
        $pedido = self::RAIZ."/pedidos/{$id}.json";
        $resposta = self::RAIZ."/respostas/{$id}.json";
        $agora = now()->getTimestamp();
        $total = max(1, (int) config('consultas.cib.espera_total_minutos', 30)) * 60;
        $prazo = "cib:{$id}:prazo";
        $parado = "cib:{$id}:parado";
        $vence = $emFila ? Cache::remember($prazo, $total + 86400, function () use ($disco, $pedido, $agora, $total) {
            // Um cache limpo não prorroga o prazo já entregue ao atendente.
            foreach ([$pedido, $pedido.'.atendendo'] as $arquivo) {
                if ($disco->exists($arquivo) && ($fim = $disco->json($arquivo)['expira_em'] ?? null)) {
                    return Carbon::parse($fim)->getTimestamp();
                }
            }

            return $agora + $total;
        }) : $agora + $total;
        if ($emFila) {
            $esperaSegundos = min($esperaSegundos, max(0, (int) config('consultas.cib.espera_inicial_segundos', 20)));
        }
        $limite = now()->addSeconds($esperaSegundos);

        // O relógio começa na primeira passagem, inclusive se o atendente estiver parado.
        // Uma resposta já entregue tem precedência sobre um batimento que ficou velho.
        if (! $disco->exists($resposta)) {
            $vivo = $this->atendenteVivo();
            if ($emFila && $agora >= $vence) {
                $disco->delete([$pedido, $pedido.'.atendendo']);
                Cache::forget($parado);

                return ['status' => 'expirado', 'mensagem' => 'A Receita não respondeu a tempo.'];
            }

            if (! $vivo) {
                if ($emFila) {
                    $parouEm = Cache::remember($parado, $total, fn () => $agora);
                    if ($agora - $parouEm < (int) config('consultas.cib.atendente_parado_minutos', 10) * 60) {
                        return ['status' => 'aguardando'];
                    }
                    $disco->delete([$pedido, $pedido.'.atendendo']);
                }

                return ['status' => 'indisponivel', 'mensagem' => 'O atendente do CIB está parado.'];
            }
            if ($emFila) {
                Cache::forget($parado);
            }

            // Em reentregas só lemos a fila. Regravar perderia a vez e duplicaria o trabalho
            // enquanto o atendente está com o arquivo aberto.
            if ($disco->exists($pedido) || $disco->exists($pedido.'.atendendo')) {
                return ['status' => 'aguardando'];
            }
            if (! $disco->exists($resposta)) {
                $dados = $this->pedidoPara($id, $alvo);
                if ($emFila) {
                    $dados['expira_em'] = Carbon::createFromTimestampUTC($vence)->toIso8601String();
                }
                $disco->put("{$pedido}.tmp", json_encode($dados, JSON_THROW_ON_ERROR));
                $disco->move("{$pedido}.tmp", $pedido);
            }
        }

        while (! $disco->exists($resposta)) {
            if (now()->gte($limite) || now()->getTimestamp() >= $vence) {
                if ($emFila && now()->getTimestamp() < $vence) {
                    return ['status' => 'aguardando'];
                }
                $disco->delete([$pedido, $pedido.'.atendendo']);

                return ['status' => $emFila ? 'expirado' : 'erro', 'mensagem' => 'A Receita não respondeu a tempo.'];
            }
            $this->aguardar();
        }

        $dados = (array) json_decode((string) $disco->get($resposta), true);
        $disco->delete([$resposta, $pedido]);
        if ($emFila) {
            Cache::forget($parado);
            // O worker pode reler depois do prazo uma resposta que chegou a tempo.
            if (isset($dados['consultado_em']) && Carbon::parse($dados['consultado_em'])->getTimestamp() > $vence) {
                return ['status' => 'expirado', 'mensagem' => 'A Receita não respondeu a tempo.'];
            }
            if (($dados['status'] ?? 'erro') !== 'erro') {
                Cache::forget($prazo);
            }
        }

        return [
            'status' => (string) ($dados['status'] ?? 'erro'),
            'imovel' => is_array($dados['imovel'] ?? null) ? $dados['imovel'] : null,
            'municipio_ibge' => isset($dados['municipio_ibge']) ? (int) $dados['municipio_ibge'] : null,
            'mensagem' => isset($dados['mensagem']) ? (string) $dados['mensagem'] : null,
        ];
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
