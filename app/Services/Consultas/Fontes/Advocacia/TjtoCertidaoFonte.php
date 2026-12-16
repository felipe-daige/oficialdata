<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Dto\TjtoCertidaoConsultaV1;
use App\Services\Consultas\Dto\TjtoCertidaoResultadoV1;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;
use App\Services\Consultas\Providers\TjtoCertidoesProvider;
use App\Services\Consultas\Tjto\CertidaoTjtoDocumento;
use App\Support\DataBr;

/** Certidão automática TJTO: somente eproc/polo passivo; cada tipo/grau tem gate independente. */
class TjtoCertidaoFonte implements FonteCoberturaAlvo, FonteComercial, FonteDocumentoVigente
{
    public function __construct(private string $tipo, private int $grau)
    {
        if (! isset(TjtoCertidoesProvider::COMPETENCIAS[$tipo]) || ! in_array($grau, [1, 2], true)
            || ($grau === 2 && TjtoCertidoesProvider::COMPETENCIAS[$tipo] > 3)) {
            throw new \InvalidArgumentException('Modalidade automática TJTO não oferecida pelo formulário.');
        }
    }

    public function chave(): string
    {
        return "certidao_tjto_{$this->tipo}_{$this->grau}g";
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjto_certidoes';
    }

    public function slug(): string
    {
        return "tjto-certidoes/{$this->grau}/{$this->tipo}/emitir";
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function aceitaPessoa(): array
    {
        $pessoas = in_array($this->tipo, ['falencia', 'execucao_fiscal'], true) ? ['PF'] : ['PF', 'PJ'];

        return array_values(array_filter($pessoas, fn ($p) => (bool) config("consultas.providers.tjto_certidoes.capacidades.{$this->grau}.{$this->tipo}.{$p}", false)));
    }

    public function pronta(): bool
    {
        return $this->aceitaPessoa() !== []
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $e = TjtoCertidaoConsultaV1::de($alvo);

        return $this->pronta() && $e->valida() && in_array($e->tipoPessoa(), $this->aceitaPessoa(), true);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O TJTO exige documento e nome reais. Esta certidão automática cobre somente eproc/polo passivo; '
            .'tipo, grau e PF/PJ precisam de homologação. Requerimento manual e custas não estão liberados.';
    }

    public function foraDeCobertura(array $alvo): ?string
    {
        return $this->aplicavelPara($alvo) ? null : $this->motivoIndisponivel($alvo);
    }

    public function params(array $alvo): array
    {
        $e = TjtoCertidaoConsultaV1::de($alvo);

        return ['documento' => $e->documento, 'nome' => $e->nome];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $dados = (array) ($raw['data'][0] ?? []);
        $pdf = base64_decode((string) ($dados['comprovante_bytes_base64'] ?? ''), true);
        $d = CertidaoTjtoDocumento::de($pdf === false ? '' : $pdf);
        // `verificada=false` é o verificador fora do alcance (sessão caída depois da emissão), com o PDF já
        // conferido pelo provider. Verificador que responde e não confirma nem chega aqui como sucesso.
        if ($status !== 'sucesso' || ! is_bool($dados['verificada'] ?? null)
            || $d->grau !== $this->grau || $d->tipo !== $this->tipo || $d->veredito === null
            || $d->documento !== ($dados['documento_consultado'] ?? null)
            || $d->codigo !== ($dados['certidao_codigo'] ?? null)) {
            return $this->bloco(['status' => 'INDETERMINADO', 'status_consulta' => 'INDETERMINADO',
                'nada_consta' => null, 'motivo' => $raw['motivo'] ?? null,
                'mensagem' => $raw['_motivo'] ?? $raw['errors'][0] ?? 'O TJTO não confirmou uma certidão deste alvo/modalidade. Não há veredito.',
                'requerimento_url' => ($raw['motivo'] ?? null) === 'REQUERIMENTO_MANUAL' ? 'https://app.tjto.jus.br/certidao/Home/Inicio?origem=eproc' : null]);
        }
        $emissao = substr((string) $d->emissao, 0, 10);
        $data = DataBr::parse($emissao);

        return $this->bloco(array_replace($d->paraArray(), [
            'status' => 'Negativa', 'status_consulta' => 'CONCLUIDA',
            'data_validade' => $d->validadeDias !== null && $data !== null ? $data->addDays($d->validadeDias)->format('d/m/Y') : null,
            'verificador' => $dados['verificador'] ?? null, 'verificada' => $dados['verificada'],
            'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'],
            'mensagem' => "O TJTO emitiu certidão negativa {$this->grau}º grau, automática sobre o eproc e polo passivo. "
                .'Não abrange os demais acervos, segredo/sigilo nem as demais exclusões descritas no PDF. '
                .'Pessoa jurídica se sujeita às despesas previstas pelo tribunal. Encaminhamento manual não é veredito.'
                .($dados['verificada'] ? '' : ' O verificador do tribunal estava fora de alcance na emissão; confira a autenticidade pelo código no PDF.'),
            'emissao_data' => $emissao,
        ]));
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        // DataBr recebe só d/m/Y: evita interpretar a data/hora brasileira como m/d/Y.
        $bloco['emissao_data'] = isset($bloco['emissao_data']) ? substr($bloco['emissao_data'], 0, 10) : null;

        return $bloco;
    }

    public function manifesto(): ManifestoFonte
    {
        return new ManifestoFonte($this->chave(), 'v1', (string) config('consultas.fonte_nome.'.$this->chave()),
            'Tribunal de Justiça do Estado do Tocantins', 'Certidão automática eproc, polo passivo; manual e custas dependem de homologação separada.',
            ['TO'], TjtoCertidaoConsultaV1::class, TjtoCertidaoResultadoV1::class,
            [new ManifestoCodigo(200, 'sucesso', 'PDF oficial e verificador confirmados.', false, false),
                new ManifestoCodigo(422, 'fatal', 'Manual/custas ou documento divergente; sem veredito, devolve o valor.', true, false),
                new ManifestoCodigo(503, 'retry', 'Formulário/PDF/verificador indisponível.', true, true)],
            ['documento_com_vigencia', 'cookie_isolado', 'somente_automatico'], null, null,
            "tests/Fixtures/TjtoCertidoes/{$this->tipo}_{$this->grau}g_pf.txt");
    }

    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
