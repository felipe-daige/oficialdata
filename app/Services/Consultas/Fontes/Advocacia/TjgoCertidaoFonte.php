<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Tjgo\CertidaoTjgoConsulta;
use App\Services\Consultas\Tjgo\CertidaoTjgoDocumento;

/** Seis negativas automáticas medidas; demais espécies não integradas. */
class TjgoCertidaoFonte implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente
{
    public function __construct(private string $tipo, private int $grau, private string $pessoa)
    {
        new CertidaoTjgoConsulta($pessoa, $grau, $tipo, []);
    }

    public function chave(): string
    {
        return 'certidao_tjgo_'.$this->tipo.'_'.$this->grau.'g_'.strtolower($this->pessoa);
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjgo_certidoes';
    }

    public function slug(): string
    {
        return 'tjgo-certidoes/'.$this->grau.'/'.$this->tipo.'/'.strtolower($this->pessoa).'/emitir';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function custoCreditos(): float
    {
        return (float) config('advocacia.custo_proprio.'.$this->chave(), 0.0);
    }

    public function aceitaPessoa(): array
    {
        return [$this->pessoa];
    }

    public function pronta(): bool
    {
        // Gate individual para cada família documental medida.
        return config('consultas.providers.tjgo_certidoes.'.$this->tipo.'_'.$this->grau.'g_'.strtolower($this->pessoa).'_habilitado', false)
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->pronta() && (new CertidaoTjgoConsulta($this->pessoa, $this->grau, $this->tipo, $alvo))->faltantes() === [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->pronta()) {
            $faltantes = (new CertidaoTjgoConsulta($this->pessoa, $this->grau, $this->tipo, $alvo))->faltantes();

            return $faltantes ? 'Para emitir no TJGO, informe: '.implode(', ', $faltantes).'.' : 'Emissão automática sujeita à confirmação do TJGO.';
        }
        if ($this->grau === 2) {
            return 'Certidão TJGO de 2º grau pausada ou não liberada neste ambiente.';
        }

        return 'Certidão TJGO em homologação; sem PDF validado nem abrangência comprovada. '
            .($this->grau === 1 ? 'Exige comarca oficial. ' : '')
            .'Positivas/homonímia podem exigir distribuidor; guia ou consulta de cópia não prova emissão automática.';
    }

    public function foraDeCobertura(array $alvo): ?string
    {
        return $this->aplicavelPara($alvo) ? null : $this->motivoIndisponivel($alvo);
    }

    public function params(array $alvo): array
    {
        // Allowlist: mantém filiação/nascimento/comarca, sem credenciais ou token de terceiros.
        return array_intersect_key($alvo, array_flip(['documento', 'cpf', 'cnpj', 'nome', 'razao_social',
            'nome_mae', 'birthdate', 'data_nascimento', 'id_comarca', 'comarca']));
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $dados = (array) ($raw['data'][0] ?? []);
        $bytes = base64_decode((string) ($dados['comprovante_bytes_base64'] ?? ''), true);
        $doc = CertidaoTjgoDocumento::de($bytes === false ? '' : $bytes);
        if ($status === 'sucesso' && ($dados['verificada'] ?? false) === true && $doc !== null
            && $doc['grau'] === $this->grau && $doc['tipo'] === $this->tipo && $doc['tipo_pessoa'] === $this->pessoa
            && $doc['documento_certidao'] === ($dados['documento_certidao'] ?? null)
            && $doc['certidao_codigo'] === ($dados['certidao_codigo'] ?? null)) {
            return [$this->chave() => $doc + ['status_consulta' => 'CONCLUIDA', 'verificada' => true,
                'verificador' => 'https://projudi.tjgo.jus.br/CertidaoPublica',
                'comprovante_bytes_base64' => $dados['comprovante_bytes_base64']],
                'consultas_realizadas' => [$this->chave()]];
        }

        // Mesmo um envelope "sucesso/Negativa" não pode fabricar uma certidão sem contrato real.
        return [$this->chave() => ['status' => 'INDETERMINADO', 'status_consulta' => 'INDETERMINADO',
            'nada_consta' => null, 'motivo' => 'NAO_HOMOLOGADA', 'mensagem' => 'Não foi possível confirmar identidade, modalidade, abrangência e original do PDF TJGO.'],
            'consultas_realizadas' => [$this->chave()]];
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        if (($bloco['grau'] ?? null) === $this->grau && ($bloco['tipo'] ?? null) === $this->tipo
            && ($bloco['tipo_pessoa'] ?? null) === $this->pessoa
            && ($bloco['verificada'] ?? false) === true && ($bloco['status'] ?? '') === 'Negativa') {
            return $bloco;
        }

        return ['status' => 'INDETERMINADO', 'nada_consta' => null];
    }
}
