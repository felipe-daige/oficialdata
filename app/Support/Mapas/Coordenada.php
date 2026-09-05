<?php

namespace App\Support\Mapas;

/**
 * Um ponto no mapa e o quanto ele merece confiança.
 *
 * A precisão não é enfeite: o satélite fica legível mesmo com o centro do CEP, mas a FACHADA não.
 * Um CEP de cidade pequena cobre o município inteiro — pedir Street View naquele centro devolve a
 * foto de uma rua qualquer, apresentada ao usuário como se fosse o endereço investigado. Por isso
 * `ROTULO` é a única precisão que libera fachada (ver PreviaLocalizacao::montar).
 */
final class Coordenada
{
    /** Casa/número exato — o Google resolveu o logradouro com o número. */
    public const PRECISAO_ROTULO = 'rotulo';

    /** Trecho de rua interpolado entre dois números conhecidos. Bom o suficiente para a fachada. */
    public const PRECISAO_RUA = 'rua';

    /** Centro do CEP ou do bairro. Serve para o satélite; NÃO serve para a fachada. */
    public const PRECISAO_APROXIMADA = 'aproximada';

    public function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly string $precisao,
        public readonly string $origem,
    ) {}

    public function ehPrecisaParaFachada(): bool
    {
        return in_array($this->precisao, [self::PRECISAO_ROTULO, self::PRECISAO_RUA], true);
    }

    public function comoTexto(): string
    {
        // 6 casas ≈ 11cm. Mais que isso é ruído e engorda a URL assinada sem mudar a imagem.
        return number_format($this->latitude, 6, '.', '').','.number_format($this->longitude, 6, '.', '');
    }

    /** @return array{latitude:float, longitude:float, precisao:string, origem:string} */
    public function toArray(): array
    {
        return [
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'precisao' => $this->precisao,
            'origem' => $this->origem,
        ];
    }
}
