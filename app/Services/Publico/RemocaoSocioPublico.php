<?php

namespace App\Services\Publico;

use App\Models\ConsultaPublicaRemocao;
use App\Models\User;
use App\Services\Rfb\NomeCanonico;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Fonte única do corte LGPD na consulta pública: quais sócios de um CNPJ saem da página e dos
 * exports porque o titular pediu e um humano aceitou.
 *
 * O corte casa por NOME CANÔNICO dentro do mesmo CNPJ — a página não tem CPF (nem mascarado) para
 * casar, e o nome é exatamente o dado que o titular quer tirar do ar. Pedido pendente não esconde
 * nada: quem decide é o operador, porque o formulário é anônimo e qualquer um pode preenchê-lo.
 */
class RemocaoSocioPublico
{
    private const CACHE_HORAS = 24;

    /** @return list<string> nomes canônicos ocultos neste CNPJ */
    public function ocultos(string $cnpj): array
    {
        return Cache::remember($this->chave($cnpj), now()->addHours(self::CACHE_HORAS), function () use ($cnpj) {
            try {
                return ConsultaPublicaRemocao::query()
                    ->where('cnpj', $cnpj)
                    ->where('status', ConsultaPublicaRemocao::ACEITA)
                    ->pluck('nome_canonico')
                    ->unique()
                    ->values()
                    ->all();
            } catch (\Throwable $e) {
                // A página pública não pode cair porque a tabela de pedidos não respondeu. Sem a
                // lista, o sócio aparece — e o erro fica no log para o operador ver.
                Log::warning('Consulta pública: lista de remoções LGPD indisponível', ['erro' => $e->getMessage()]);

                return [];
            }
        });
    }

    /**
     * Remove do quadro societário os sócios com pedido aceito e conta quantos saíram, para a página
     * dizer que houve corte em vez de fingir que o quadro está completo.
     */
    public function aplicar(array $dados): array
    {
        $cnpj = (string) ($dados['cnpj'] ?? '');
        $ocultos = $cnpj === '' ? [] : $this->ocultos($cnpj);

        if ($ocultos === []) {
            $dados['socios_ocultos'] = 0;

            return $dados;
        }

        $antes = count($dados['qsa'] ?? []);
        $dados['qsa'] = array_values(array_filter(
            $dados['qsa'] ?? [],
            fn (array $socio) => ! in_array(NomeCanonico::normalizar((string) ($socio['nome'] ?? '')), $ocultos, true),
        ));
        $dados['socios_ocultos'] = $antes - count($dados['qsa']);

        return $dados;
    }

    /** @param  array<string,mixed>  $dados  validados pelo controller */
    public function solicitar(string $cnpj, array $dados, ?string $ip, ?string $userAgent): ConsultaPublicaRemocao
    {
        return ConsultaPublicaRemocao::create([
            'cnpj' => $cnpj,
            'nome_socio' => $dados['socio'],
            'nome_canonico' => NomeCanonico::normalizar($dados['socio']),
            'solicitante_nome' => $dados['solicitante_nome'],
            'solicitante_email' => mb_strtolower(trim($dados['solicitante_email'])),
            'relacao' => $dados['relacao'],
            'mensagem' => $dados['mensagem'] ?? null,
            'status' => ConsultaPublicaRemocao::PENDENTE,
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
        ]);
    }

    public function decidir(ConsultaPublicaRemocao $pedido, bool $aceitar, User $operador, ?string $resposta = null): void
    {
        $pedido->update([
            'status' => $aceitar ? ConsultaPublicaRemocao::ACEITA : ConsultaPublicaRemocao::RECUSADA,
            'resposta' => $resposta,
            'decidido_por' => $operador->id,
            'decidido_em' => now(),
        ]);

        Cache::forget($this->chave($pedido->cnpj));
    }

    private function chave(string $cnpj): string
    {
        return 'consulta-publica:remocoes-lgpd:'.$cnpj;
    }
}
