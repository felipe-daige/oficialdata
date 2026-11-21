<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteForaDoCatalogo;
use App\Services\Consultas\Providers\PjeCertidoesProvider;
use App\Support\Documento;
use App\Support\Egresso\Egresso;

/**
 * CEAT Digital de UM TRT fixo, para a busca processual nacional (Felipe, 13/11/2026: "pode seguir
 * com a CEAT digital na busca nacional").
 *
 * 🔴 Por que existe, se a {@see CeatDigitalTrtDiretaFonte} já emite a mesma certidão: aquela escolhe
 * O TRT pela jurisdição do alvo (UF, em SP o município) — é a certidão que o cliente compra para um
 * alvo. A busca nacional pergunta "tem ação trabalhista em algum lugar?", e isso são as 24 regiões.
 * O motor grava UM bloco por chave e alvo, então cada região precisa de chave própria:
 * `ceat_trt_digital_nacional_trt{N}`, 24 instâncias desta classe no `FonteRegistry`.
 *
 * Mesmo provider, mesmo captcha, mesmo parser e o MESMO gate da direta (`pronta()` lê a liberação
 * de `ceat_trt_digital_direta`): tirar a direta de `advocacia.fontes_publicas_liberadas` tira as 24
 * da busca também — uma saída de emergência só.
 *
 * Fora do catálogo avulso ({@see FonteForaDoCatalogo}): não se vende sozinha, não entra na
 * composição da tela nem do dossiê. Só a busca da API a consulta.
 *
 * O bloco é o da direta mais o formato que a busca nacional lê: `registros[]` (número + vara),
 * `total_registros` e `relacao_limitada` quando a certidão lista mais do que o bloco guarda.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §10.
 */
class CeatDigitalTrtNacionalFonte extends CeatDigitalTrtDiretaFonte implements FonteForaDoCatalogo
{
    use Concerns\CeatNacionalPorRegiao;

    public const PREFIXO = 'ceat_trt_digital_nacional_trt';

    public function __construct(private readonly int $trt) {}

    /** @return list<string> as 24 chaves, na ordem das regiões */
    public static function chaves(): array
    {
        return array_map(fn (int $n) => self::PREFIXO.$n, range(1, 24));
    }

    /** O gate é o da direta: uma liberação só para a certidão e para a busca. */
    public function pronta(): bool
    {
        return trim((string) config('services.twocaptcha.key', '')) !== ''
            && in_array('ceat_trt_digital_direta', (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return in_array(strlen($this->doc($alvo)), [11, 14], true)
            && in_array($this->trt, PjeCertidoesProvider::trtsAtendidos(), true)
            && Egresso::pronto(PjeCertidoesProvider::ponto($this->trt));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return "A CEAT Digital do TRT{$this->trt} está sem caminho de saída agora. Nada foi cobrado por este tribunal.";
    }

    public function params(array $alvo): array
    {
        return ['documento' => $this->doc($alvo), 'trt' => $this->trt];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return $this->comRegistrosDaBusca(parent::normalizar($raw, $status));
    }

    private function doc(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }
}
