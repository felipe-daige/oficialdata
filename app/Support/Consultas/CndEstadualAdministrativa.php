<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Captcha\ImagemEstadual;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\Fonte;
use App\Support\AccountContext;
use Illuminate\Support\Facades\Auth;

/** Piloto administrativo isolado dos gates públicos e da identidade da conta pagadora. */
final class CndEstadualAdministrativa
{
    public const CHAVE = 'cnd_estadual_propria';

    /**
     * Estados em que o `CaminhoDiretoResolver` tem uma origem própria para trocar.
     *
     * 🔴 É a MESMA lista do `match` do resolver, e não pode andar sozinha: um mapa que pinta um
     * estado que o gate recusa vende o que não entrega. Quem garante isso não é a disciplina de
     * quem edita — é o teste `CndEstadualPropriaAdminTest`, que percorre as 27 UFs e exige que o
     * resolver troque a instância exatamente nestas e em nenhuma outra.
     *
     * @var list<string>
     */
    public const UFS_COM_CAMINHO = ['MG', 'RS', 'GO', 'BA', 'MS', 'MT', 'MA', 'AP', 'PB', 'DF', 'AM', 'CE', 'RR'];

    /**
     * Documento já obtido na origem, emissão autônoma ainda não fechada — e o que falta em cada um.
     *
     * Não é "disponível" (o gate recusa) nem "não existe" (o caminho está medido). O mapa mostra a
     * diferença porque ela é a fila de trabalho: são as 4 UFs mais perto de entrar.
     *
     * @var array<string, string>
     */
    public const UFS_EM_HOMOLOGACAO = [
        // Nota vazia = o mapa mostra o ESTADO e nada mais; a UF segue em homologação.
        'PE' => '',
        'SP' => 'Depende de resolver a autonomia da sessão.',
        'AL' => 'Documento obtido; emissão pendente.',
        'SC' => 'Documento obtido; emissão pendente.',
    ];

    public static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }

    public static function permitida(): bool
    {
        return (bool) self::ator()?->is_admin;
    }

    public static function atorContinuaAdmin(?int $id): bool
    {
        return $id !== null && User::whereKey($id)->where('is_admin', true)->exists();
    }

    /**
     * A própria se pede por ESTADO, e o estado vem de um de dois lugares.
     *
     * Precedência idêntica à do {@see \App\Services\Consultas\CndEstadualMultiUf::grupos()}:
     * a seleção de UFs do alvo manda, e o `uf` do endereço é o fallback de quem não abriu o
     * seletor. Exigir `uf` como fazia antes travava justamente o pedido que o seletor existe para
     * permitir — pedir a CND de MT para um alvo sediado em GO.
     */
    public static function validarEntrada(\Illuminate\Http\Request $request, array $fontes): void
    {
        if (! in_array(self::CHAVE, $fontes, true)) {
            return;
        }
        $request->validate(['dados_pf' => 'required|array|min:1']);
        foreach ((array) $request->input('dados_pf', []) as $i => $linha) {
            $ufs = array_values(array_filter((array) ($linha['cnd_estadual_ufs'] ?? [])));
            $campo = $ufs === [] ? 'dados_pf.'.$i.'.uf' : 'dados_pf.'.$i.'.cnd_estadual_ufs';
            $ufs = $ufs === [] ? [(string) ($linha['uf'] ?? '')] : $ufs;
            foreach ($ufs as $uf) {
                if (! \App\Support\Uf::valida(is_string($uf) ? $uf : null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        $campo => 'Selecione ao menos um estado válido para a CND Estadual — própria.',
                    ]);
                }
            }
        }
    }

    /** Só caminhos já implementados e com configuração técnica disponível. Não faz rede. */
    public static function origemConfigurada(Fonte $origem): bool
    {
        if (app(\App\Services\Consultas\FonteRegistry::class)->indisponivel($origem->chave())) {
            return false;
        }

        return match ($origem->provider()) {
            'sefaz_mg_cdt' => $origem->pronta(), // Inclui o certificado A1 obrigatório.
            'sefaz_rs_csf' => filled(config('consultas.providers.sefaz_rs.formulario_url')),
            'sefaz_go_certidao' => filled(config('consultas.providers.sefaz_go.pedido_url')),
            'sefaz_ba_dscre' => filled(config('consultas.providers.sefaz_ba.formulario_url')),
            'sefaz_mt_cnd' => filled(config('consultas.providers.sefaz_mt.formulario_url')),
            'sefaz_ms_pndfis', 'sefaz_ma_cnd' => self::ocrConfigurado($origem->provider() === 'sefaz_ms_pndfis' ? 'MS' : 'MA'),
            'sefaz_ap_certidao', 'sefaz_pb_certidao', 'sefaz_df_certidao', 'sefaz_am_certidao', 'sefaz_ce_certidao' => filled(config('rpa.sefaz_'.substr($origem->provider(), 6, 2).'.base_url')) && filled(config('rpa.token')),
            // RR: a tarefa paga nominal foi consumida. Só um runtime local explicitamente
            // provisionado para o piloto pode habilitar novos pedidos; URL/token não bastam.
            'sefaz_rr_certidao' => $origem instanceof \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte
                && $origem->prontaParaPilotoAdministrativo(),
            // PE: equivalência; SP: autonomia; AL/SC: emissão pelo job ainda pendente.
            default => false,
        };
    }

    private static function ocrConfigurado(string $uf): bool
    {
        return ImagemEstadual::selecionar($uf, true, app(TwoCaptcha::class))?->configurado() === true;
    }
}
