<?php

namespace App\Services\Publico;

use App\Models\ConsultaPublicaRemocao;
use App\Models\User;
use App\Services\Rfb\NomeCanonico;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Fonte única do corte LGPD na consulta pública: quais sócios de um CNPJ saem da página e dos
 * exports porque o titular pediu.
 *
 * Política de 11/12/2026 (Felipe): quem pede sai NA HORA, só das páginas públicas. A área logada
 * e a API seguem com o dado (legítimo interesse, cliente identificado). Recusar gerava reclamação
 * e denúncia; esconder o nome de uma página de visita não custa nada ao produto.
 *
 * O corte casa por NOME CANÔNICO dentro da mesma RAIZ de CNPJ (8 primeiros caracteres): o pedido
 * feito na matriz vale para as filiais, que repetem o mesmo quadro societário. A página não tem
 * CPF (nem mascarado) para casar, e o nome é exatamente o dado que o titular quer tirar do ar.
 * Só `aceita` esconde; o operador ainda pode desfazer em `/app/admin/remocoes-lgpd`.
 */
class RemocaoSocioPublico
{
    private const CACHE_HORAS = 24;

    public const RESPOSTA_AUTOMATICA = 'Ocultado na hora, pelo formulário da página pública.';

    /** Texto no lugar da razão social/nome fantasia que É o nome do titular (firma individual, MEI). */
    public const NOME_OCULTO = 'Nome oculto a pedido do titular';

    /** @return list<string> nomes canônicos ocultos neste CNPJ (e nas outras unidades da mesma raiz) */
    public function ocultos(string $cnpj): array
    {
        $raiz = self::raiz($cnpj);

        return Cache::remember($this->chave($cnpj), now()->addHours(self::CACHE_HORAS), function () use ($raiz) {
            try {
                return ConsultaPublicaRemocao::query()
                    ->where('cnpj', 'like', $raiz.'%')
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

        // Firma individual e MEI têm o nome do titular na razão social (e às vezes na fantasia):
        // tirar só do quadro deixava o nome no título da página.
        foreach (['razao_social', 'nome_fantasia'] as $campo) {
            $valor = $dados[$campo] ?? null;
            if (is_string($valor) && $valor !== '' && $this->contemAlgum($valor, $ocultos)) {
                $dados[$campo] = self::NOME_OCULTO;
                $dados['nome_empresa_oculto'] = true;
            }
        }

        return $dados;
    }

    /** O texto contém algum dos nomes, palavra por palavra (não casa pedaço de palavra)? */
    private function contemAlgum(string $texto, array $nomesCanonicos): bool
    {
        $palavras = fn (string $t) => ' '.implode(' ', preg_split('/[^A-Z0-9]+/', NomeCanonico::normalizar($t), -1, PREG_SPLIT_NO_EMPTY)).' ';
        $alvo = $palavras($texto);

        foreach ($nomesCanonicos as $nome) {
            $agulha = $palavras($nome);
            if (trim($agulha) !== '' && str_contains($alvo, $agulha)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reenvio do mesmo e-mail para o mesmo sócio enquanto o pedido está pendente é CORREÇÃO, não
     * pedido novo: atualiza o existente e preserva o `created_at`, que conta o prazo de 15 dias da
     * resposta. Pedido já decidido não reabre — reenvio depois dele é pedido novo.
     *
     * @param  array<string,mixed>  $dados  validados pelo controller
     */
    public function solicitar(string $cnpj, array $dados, ?string $ip, ?string $userAgent): ConsultaPublicaRemocao
    {
        $nomeCanonico = NomeCanonico::normalizar($dados['socio']);
        $email = mb_strtolower(trim($dados['solicitante_email']));

        // Pedido aberto (pendente antigo ou já aceito) do mesmo e-mail para o mesmo sócio é
        // CORREÇÃO, não pedido novo. Recusado não reabre: o reenvio vira pedido novo.
        $pedido = ConsultaPublicaRemocao::query()
            ->where('cnpj', $cnpj)
            ->where('nome_canonico', $nomeCanonico)
            ->where('solicitante_email', $email)
            ->whereIn('status', [ConsultaPublicaRemocao::PENDENTE, ConsultaPublicaRemocao::ACEITA])
            ->oldest('id')
            ->first()
            ?? new ConsultaPublicaRemocao([
                'cnpj' => $cnpj,
                'nome_canonico' => $nomeCanonico,
                'solicitante_email' => $email,
            ]);

        if ($pedido->status !== ConsultaPublicaRemocao::ACEITA) {
            $pedido->fill([
                'status' => ConsultaPublicaRemocao::ACEITA,
                'resposta' => self::RESPOSTA_AUTOMATICA,
                'decidido_por' => null,
                'decidido_em' => now(),
            ]);
        }

        $pedido->fill([
            'nome_socio' => $dados['socio'],
            'solicitante_nome' => $dados['solicitante_nome'],
            'relacao' => $dados['relacao'],
            // Reenvio sem mensagem não apaga a que veio antes.
            'mensagem' => filled($dados['mensagem'] ?? null) ? $dados['mensagem'] : $pedido->mensagem,
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
        ])->save();

        Cache::forget($this->chave($cnpj));

        return $pedido;
    }

    /**
     * Pedido que chega por e-mail para várias empresas de uma vez (ex.: sócio em 50 CNPJs). Cria
     * um registro aceito por CNPJ, pulando o que já está oculto na mesma raiz.
     *
     * @param  list<string>  $cnpjs  só dígitos/letras, 14 caracteres
     * @return array{criados:int, ja_ocultos:int}
     */
    public function ocultarEmLote(string $nomeSocio, array $cnpjs, string $solicitanteNome, string $email, string $relacao, ?string $nota, User $operador): array
    {
        $nomeCanonico = NomeCanonico::normalizar($nomeSocio);
        $email = mb_strtolower(trim($email));
        $criados = 0;
        $jaOcultos = 0;

        foreach (array_values(array_unique($cnpjs)) as $cnpj) {
            if (in_array($nomeCanonico, $this->ocultos($cnpj), true)) {
                $jaOcultos++;

                continue;
            }

            ConsultaPublicaRemocao::create([
                'cnpj' => $cnpj,
                'nome_socio' => mb_strtoupper(trim($nomeSocio)),
                'nome_canonico' => $nomeCanonico,
                'solicitante_nome' => $solicitanteNome,
                'solicitante_email' => $email,
                'relacao' => $relacao,
                'mensagem' => 'Pedido por e-mail, ocultado em lote pelo admin.',
                'status' => ConsultaPublicaRemocao::ACEITA,
                'resposta' => $nota,
                'decidido_por' => $operador->id,
                'decidido_em' => now(),
            ]);
            Cache::forget($this->chave($cnpj));
            $criados++;
        }

        return ['criados' => $criados, 'ja_ocultos' => $jaOcultos];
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

    public static function raiz(string $cnpj): string
    {
        return mb_substr(mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $cnpj)), 0, 8);
    }

    private function chave(string $cnpj): string
    {
        return 'consulta-publica:remocoes-lgpd:raiz:'.self::raiz($cnpj);
    }
}
