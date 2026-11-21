<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteForaDoCatalogo;
use App\Services\Consultas\Providers\CeatDiretaProvider;
use App\Support\Documento;

/**
 * CEAT "física" de UM TRT fixo, para a busca processual nacional (Felipe, 16/11/2026: "comece pela
 * CEAT física"). Irmã da {@see CeatDigitalTrtNacionalFonte}: a Digital lista o acervo do PJe; esta
 * lista o acervo que veio antes dele (papel, SAP, SIAP, SPT), que é onde mora o passivo trabalhista
 * antigo de uma empresa.
 *
 * 🔴 Só os TRTs de {@see self::TRTS}: aqueles cuja CEAT oficial NÃO é o app de certidões do PJe. Nos
 * outros 15 a física é o MESMO documento da Digital (estratégia `pje` do {@see CeatDiretaProvider}),
 * e consultar os dois cobraria captcha duas vezes pela mesma relação.
 *
 * 🔴 Só caminho nosso. TRT sem estratégia direta pronta (TRT1 com o legado desligado, TRT5 e TRT11
 * fora da lista do robô) fica `nao_executado` na matriz: a revenda paga (R$ 0,24, `607` billable)
 * nunca entra na busca.
 *
 * Mesmo gate da `ceat_trt_direta` (`pronta()` lê a liberação dela): tirá-la de
 * `advocacia.fontes_publicas_liberadas` tira estas também. Fora do catálogo avulso.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §11.
 */
class CeatTrtNacionalFonte extends CeatTrtDiretaFonte implements FonteForaDoCatalogo
{
    use Concerns\CeatNacionalPorRegiao;

    public const PREFIXO = 'ceat_trt_nacional_trt';

    /**
     * TRTs cuja CEAT oficial tem acervo próprio (legado, sistema do tribunal ou robô) — o complemento
     * de `consultas.providers.pje_certidoes.trts_ceat_oficial`. TRT22 não publica CEAT.
     */
    public const TRTS = [1, 2, 3, 5, 7, 11, 15, 18, 21];

    public function __construct(private readonly int $trt) {}

    /** @return list<string> */
    public static function chaves(): array
    {
        return array_map(fn (int $n) => self::PREFIXO.$n, self::TRTS);
    }

    /** O gate é o da direta: uma liberação só para a certidão e para a busca. */
    public function pronta(): bool
    {
        return trim((string) config('services.twocaptcha.key', '')) !== ''
            && in_array('ceat_trt_direta', (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * A região tem caminho próprio de pé agora (estratégia direta que não é o app do PJe, com egresso).
     * O plano e a cobertura da doc perguntam isto, para não anunciar TRT que só sairia pela revenda.
     */
    public function temCaminhoProprio(): bool
    {
        $estrategia = CeatDiretaProvider::estrategia($this->trt);

        return $estrategia !== null && $estrategia !== 'pje' && CeatDiretaProvider::pronta($this->trt);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));

        return in_array(strlen((string) $documento), [11, 14], true)
            && $this->temCaminhoProprio()
            // O sistema do TRT2 pesquisa pelo documento E pelo nome — sem nome, não há pedido.
            && (CeatDiretaProvider::estrategia($this->trt) !== 'trt2' || trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? '')) !== '');
        // O requerente do TRT18 (dono da conta) é injetado no job por `SolicitanteConta`; sem ele o
        // provider recusa como `fatal` sem cobrar, e a busca estorna a parte do tribunal.
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return "A CEAT do acervo físico do TRT{$this->trt} está sem caminho próprio agora. Nada foi cobrado por este tribunal.";
    }

    public function params(array $alvo): array
    {
        return ['trt' => $this->trt] + parent::params($alvo);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return $this->comRegistrosDaBusca(parent::normalizar($raw, $status));
    }
}
