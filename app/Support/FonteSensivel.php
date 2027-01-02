<?php

namespace App\Support;

use App\Http\Controllers\Dashboard\ConsultaKycEmpresaController;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\Monitoramento\LeituraProcessos;
use Illuminate\Support\Facades\Auth;

/**
 * Fonte SENSÍVEL liberada por CONTA — quem pode consultar dado pessoal de terceiro.
 *
 * São dois eixos em série, e eles respondem perguntas diferentes:
 *
 * 1. **A fonte exige liberação por conta?** `advocacia.fontes_liberacao_por_conta`. Decisão de
 *    PRODUTO, global, uma vez.
 * 2. **Esta conta foi liberada?** o mapa `accounts.fontes_sensiveis_liberadas`. Ato de OPERADOR,
 *    um cliente por vez, com motivo na trilha administrativa.
 *
 * 🔴 **O critério do eixo 1 é a ORIGEM do dado, não a natureza dele.** `advocacia.fontes_sensiveis`
 * é outra lista e outro controle: ela exige FINALIDADE declarada a cada consulta, e vale para dado
 * pessoal de terceiro venha de onde vier — certidão criminal do TJMG e antecedentes da PF estão
 * lá e continuam abertos a todos, porque vêm de provedor com contrato e não há a quem identificar
 * além de quem já declara a finalidade. Aqui entram as fontes cuja origem não se consegue nomear:
 * o agregador do Telegram, sem contrato e sem DPA. Unir as duas listas foi o erro da primeira
 * versão — tirar uma fonte deste gate apagava junto a exigência de finalidade dela.
 *
 * É a mesma forma de `AcessoApi` (plano + liberação manual) e de [[JanelaFonte]] (janela + admin).
 * A diferença de propósito é que ali o segundo gate mede MATURIDADE do produto; aqui ele nomeia o
 * responsável pela consulta. Liberar não é conceder desconto nem plano: é registrar que aquela
 * conta declarou finalidade, assinou o termo e responde pelo uso.
 *
 * 🔴 **A liberação é da CONTA, não da pessoa.** Quem contrata, declara finalidade e assina é o
 * escritório; o membro herda. Ler `is_admin` ou o mapa do ATOR daria acesso a colaborador de conta
 * não liberada só porque ele é dono de outra conta sua. Por isso o mapa sai sempre de
 * `accountOwner()->ownedAccount()`.
 *
 * 🔴 **Sem ator resolvível, NÃO restringe — deliberado, mesma razão da `JanelaFonte`.**
 * `chavesDisponiveis()` roda dentro do job (`AplicabilidadeMatriz`), onde não há sessão. Se a
 * ausência de ator virasse "bloqueado", o worker recusaria fonte de um lote **já cobrado** — a
 * venda indevida viraria calote nosso. A trava que protege o titular do dado é a da REQUISIÇÃO,
 * que é onde a compra acontece, e ela está no catálogo e na porta da API.
 *
 * ⚠️ **Não substitui a finalidade declarada.** Continuam valendo, sem mudança: a declaração LGPD
 * por consulta (`advocacia.sensivel.finalidade_min`), a trilha em `consulta_lotes` e a exigência
 * de `finalidade` em toda chamada de API. Este gate diz QUEM pode perguntar; aquele registra POR
 * QUÊ perguntou.
 */
final class FonteSensivel
{
    /**
     * As chaves do eixo — as fontes que só rodam na conta habilitada.
     *
     * ⚠️ NÃO é `advocacia.fontes_sensiveis`. Aquela lista responde "exige finalidade declarada?" e
     * inclui dado criminal de tribunal e da PF, que vêm de provedor COM contrato e seguem abertos.
     * Esta responde "a origem obriga a identificar quem consulta?" — ver o docblock da classe.
     *
     * @return list<string>
     */
    public static function chavesDoEixo(): array
    {
        $padrao = array_fill_keys((array) config('advocacia.fontes_liberacao_por_conta', []), true);
        $decisoes = app(ComercialParametroService::class)->definicoesFontesRestritas();
        $chaves = array_values(array_filter(array_keys(array_filter(array_replace($padrao, $decisoes))),
            fn (string $chave) => ! self::somenteAdmin($chave)));
        sort($chaves);

        return $chaves;
    }

    /** A fonte exige liberação por conta? */
    public static function exigeLiberacao(string $chave): bool
    {
        return self::somenteAdmin($chave) || in_array($chave, self::chavesDoEixo(), true);
    }

    /** Esta requisição pode selecionar e executar a fonte? Lê o ATOR, nunca `Auth::user()` direto. */
    public static function liberada(string $chave): bool
    {
        return self::liberadaPara(self::ator(), $chave);
    }

    /** A liberação manual da conta não substitui o papel administrativo durante um piloto. */
    public static function somenteAdmin(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_somente_admin', []), true);
    }

    /** Venda só no pedido avulso de quem está logado: não entra em página pública, kit nem monitoramento. */
    public static function soAvulsa(string $chave): bool
    {
        return self::somenteAdmin($chave) || in_array($chave, (array) config('advocacia.fontes_so_avulsas', []), true);
    }

    /**
     * O que o Crédito Completo mostra no Estúdio. A Quod não é `somenteAdmin()`: clientes do KYC a compram
     * e leem o próprio lote fora daqui.
     */
    public static function visivelNoEstudio(string $chave): bool
    {
        return ! in_array($chave, (array) config('advocacia.fontes_credito_estudio', []), true) || self::liberada('serasa');
    }

    public const CHECAGEM_EMPRESA = 'checagem_empresa';

    public const CONHECER = 'conhecer';

    public const CREDITO_COMPLETO = 'credito_completo';

    public const BUSCA_NACIONAL = 'busca_processual_nacional';

    /** Estado da oferta. As rotas que executam ou abrem resultados continuam usando os próprios gates. */
    public static function restrita(string $chave): bool
    {
        $ator = self::ator();

        return match ($chave) {
            self::CHECAGEM_EMPRESA => ! ConsultaKycEmpresaController::liberada($ator),
            self::CONHECER => ! RelatorioPedidoService::conhecerLiberado($ator),
            self::CREDITO_COMPLETO => ! self::liberada('serasa'),
            default => ! self::liberadaPara($ator, $chave) || ! self::visivelNoEstudio($chave),
        };
    }

    /** A publicação e a saúde públicas continuam com as regras do catálogo original. */
    public static function liberadaNaVitrinePublica(string $chave): bool
    {
        if (self::soAvulsa($chave)) {
            return self::ator() !== null && self::liberada($chave);
        }

        return ! self::restritaNoConfig($chave) || self::contaLiberada(self::ator(), $chave);
    }

    public static function restritaNoConfig(string $chave): bool
    {
        return in_array($chave, (array) config('advocacia.fontes_liberacao_por_conta', []), true);
    }

    /** @return array{estado: string, estado_label: string, pedir_acesso_url: string} */
    public static function ofertaRestrita(string $nome): array
    {
        $url = trim((string) config('support.comercial_whatsapp_url'));
        $email = self::ator()?->accountOwner()->email;
        $mensagem = "Olá! Quero pedir acesso à consulta {$nome} no OficialData. Conta: {$email}.";

        return [
            'estado' => 'restrita',
            'estado_label' => 'Restrita',
            'pedir_acesso_url' => $url === '' ? '/app/investigacao/estudio#conta/suporte'
                : $url.(str_contains($url, '?') ? '&' : '?').'text='.rawurlencode($mensagem),
        ];
    }

    /** Protege as leituras que devolvem o lote inteiro, inclusive arquivos já gerados. */
    public static function podeVerLote(ConsultaLote $lote): bool
    {
        if (self::liberada('serasa')) {
            return true;
        }

        if (array_filter((array) $lote->fontes_selecionadas, self::somenteAdmin(...))) {
            return false;
        }

        return ! $lote->resultados()->whereRaw("jsonb_exists_any(resultado_dados, array['serasa'])")->exists();
    }

    public static function liberadaPara(?User $user, string $chave): bool
    {
        if (self::somenteAdmin($chave)) {
            return (bool) $user?->is_admin;
        }

        if (! self::exigeLiberacao($chave)) {
            return true;
        }

        return self::contaLiberada($user, $chave);
    }

    private static function contaLiberada(?User $user, string $chave): bool
    {
        // Ver o 🔴 do docblock: fora de requisição não há quem barrar, e barrar aqui quebraria o
        // job de um lote pago.
        if (! $user) {
            return app()->runningInConsole();
        }

        if ($user->is_admin) {
            return true;
        }

        return array_key_exists($chave, self::mapaDe($user));
    }

    /**
     * As fontes sensíveis liberadas para a conta desta pessoa, com quem liberou e quando.
     *
     * @return array<string, array{em: string, por: int|null}>
     */
    public static function mapaDe(?User $user): array
    {
        $dono = $user?->accountOwner();
        if ($dono === null) {
            return [];
        }

        return LeituraProcessos::lembrar('fontes-sensiveis:'.$dono->id,
            fn () => (array) ($dono->ownedAccount()->first()?->fontes_sensiveis_liberadas ?? []));
    }

    /**
     * O ATOR da requisição — quem está operando, não o dono da conta.
     *
     * 🔴 `ResolveAccountContext` faz `Auth::setUser($owner)` em rota de conta: ler daqui sem o
     * contexto erra nas duas direções. Mesma resolução da `JanelaFonte` e da `BuscaBens`.
     */
    public static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
