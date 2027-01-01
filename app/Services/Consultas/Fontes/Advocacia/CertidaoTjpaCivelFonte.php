<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Contracts\FonteDocumentoEntrega;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteRecusaDefinitiva;
use App\Services\Consultas\Dto\TjpaCertidaoConsultaV1;
use App\Services\Consultas\Dto\TjpaCertidaoResultadoV1;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;
use App\Support\Uf;

class CertidaoTjpaCivelFonte implements FonteComercial, FonteDocumentoEntrega, FonteDocumentoVigente, FonteRecusaDefinitiva
{
    public const CHAVE = 'certidao_tjpa_civel';

    public const TITULO = 'CERTIDÃO DE DISTRIBUIÇÃO DE FEITOS CÍVEIS';

    public const NATUREZA = 'Cível';

    public const TIPO = 1;

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function provider(): string
    {
        return 'rpa_tjpa_certidoes';
    }

    public function slug(): string
    {
        return 'tjpa/certidao';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    public function pronta(): bool
    {
        return in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true)
            && filled(config('rpa.token'))
            && filled(config('rpa.base_url'));
    }

    public function aplicavelPara(array $alvo): bool
    {
        return TjpaCertidaoConsultaV1::doAlvo($alvo)->completa();
    }

    public function recusaDefinitiva(array $alvo): ?string
    {
        $pedido = TjpaCertidaoConsultaV1::doAlvo($alvo);
        if ($pedido->pf() && filled($pedido->nacionalidade) && ! TjpaCertidaoConsultaV1::brasileira($pedido->nacionalidade)) {
            return 'A consulta do TJPA para CPF só está disponível para pessoas de nacionalidade brasileira.';
        }
        if ($pedido->pf() && filled($pedido->ufNascimento) && ! Uf::valida($pedido->ufNascimento)) {
            return 'Informe uma sigla válida para a UF de nascimento.';
        }

        return null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return TjpaCertidaoConsultaV1::doAlvo($alvo)->pf()
            ? 'A certidão do TJPA exige CPF, nome completo, nome da mãe, data de nascimento, estado civil, nacionalidade brasileira e UF de nascimento válida. Nada foi cobrado.'
            : 'A certidão do TJPA exige CNPJ numérico válido e razão social. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        $pedido = TjpaCertidaoConsultaV1::doAlvo($alvo);

        return [
            'documento' => $pedido->documento,
            'natureza' => self::NATUREZA,
            'tipo_certidao' => self::TIPO,
        ] + ($pedido->pf() ? [
            'nome' => $pedido->nome,
            'nome_mae' => $pedido->nomeMae,
            'birthdate' => $pedido->nascimento,
            'estado_civil' => $pedido->estadoCivil,
            'nacionalidade' => $pedido->nacionalidade,
            'uf_nascimento' => $pedido->ufNascimento,
        ] : ['razao_social' => $pedido->nome]);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $resultado = $raw['resultado'] ?? null;
        if ($status !== 'sucesso' || ! $resultado instanceof TjpaCertidaoResultadoV1) {
            $resultado = TjpaCertidaoResultadoV1::indisponivel($raw['mensagem'] ?? $raw['_motivo'] ?? null);
        }

        return [$this->chave() => $resultado->bloco()];
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return ($bloco['status'] ?? null) === 'Negativa' && filled($bloco['comprovante_arquivo'] ?? null)
            ? $bloco : [];
    }

    public function manifesto(): ManifestoFonte
    {
        return new ManifestoFonte(
            chave: $this->chave(),
            versao: 'v1',
            nomePublico: (string) config('consultas.fonte_nome.'.$this->chave()),
            orgao: 'Tribunal de Justiça do Estado do Pará',
            descricao: (string) config('advocacia.catalogo_fontes.'.$this->chave().'.descricao'),
            jurisdicao: ['PA'],
            entradaDto: TjpaCertidaoConsultaV1::class,
            saidaDto: TjpaCertidaoResultadoV1::class,
            codigos: [
                new ManifestoCodigo(200, 'sucesso', 'Negativa com PDF conferido ou processo encontrado com orientação de análise.', estorna: false, retenta: false),
                new ManifestoCodigo(606, 'fatal', 'Dados obrigatórios ausentes ou inválidos.', estorna: true, retenta: false),
                new ManifestoCodigo(602, 'fatal', 'Fonte fechada.', estorna: true, retenta: false),
                new ManifestoCodigo(605, 'fatal', 'Certidão indisponível sem veredito.', estorna: true, retenta: false),
            ],
            marcadores: ['O TJPA informa prazo de análise. O pedido à Central e a retirada ficam fora desta consulta.'],
            latenciaP50Segundos: null,
            latenciaP95Segundos: null,
            exemplo: '',
        );
    }
}
