<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Tjmt\SecModalidade;
use App\Support\DataBr;
use App\Support\Monitoramento\CalendarioForense;
use Carbon\CarbonImmutable;

/**
 * Certidões online do TJMT pelo SEC — produto próprio, grátis na origem, emissão na hora. Uma classe,
 * seis modalidades (`SecModalidade`). Medido em 2026-10-15: docs/provedores/tjmt/certidoes-sec.md.
 *
 * O que cada uma cobre — declarado nos chips do card ANTES do pagamento, e o que muda a LEITURA vai no
 * campo `leitura` do chip (`RessalvaDeLeitura`), nunca repetido na mensagem do bloco:
 * - 1º grau cível/criminal: processos EM ANDAMENTO em que a pessoa é RÉ (Justiça Comum e Juizados);
 * - 2º grau cível/criminal: originários e recursos, polo ativo e passivo, últimos 20 anos;
 * - eleitoral 1º grau: processos criminais em andamento e arquivados em que a pessoa é ré (emite positiva);
 * - eleitoral 2º grau: feitos criminais na instância, para fins da LC 64/1990.
 * Só pessoa física, e o TJMT exige a data de nascimento.
 */
class TjmtCertidaoFonte implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente
{
    private SecModalidade $modalidade;

    public function __construct(string $tipo, int $grau)
    {
        $this->modalidade = new SecModalidade($tipo, $grau);
    }

    public function chave(): string
    {
        return $this->modalidade->chave();
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjmt_sec';
    }

    public function slug(): string
    {
        return $this->modalidade->slug();
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjmt_sec.habilitado', true)
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->foraDeCobertura($alvo) === null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->foraDeCobertura($alvo) ?? 'Certidão do TJMT indisponível no momento.';
    }

    public function foraDeCobertura(array $alvo): ?string
    {
        if (strlen($this->cpf($alvo)) !== 11) {
            return 'A certidão online do TJMT é só para pessoa física (CPF).';
        }

        return $this->nascimento($alvo) === null
            ? 'O TJMT exige a data de nascimento da pessoa para emitir esta certidão.'
            : null;
    }

    public function params(array $alvo): array
    {
        return ['documento' => $this->cpf($alvo), 'birthdate' => (string) $this->nascimento($alvo)];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => (string) ((array_filter((array) ($raw['errors'] ?? []))[0] ?? null)
                    ?? $raw['_motivo'] ?? 'O TJMT não emitiu a certidão. Isso não diz nada sobre existirem processos. Nada foi cobrado.'),
            ]);
        }

        $d = (array) ($raw['data'][0] ?? []);
        $positiva = ($d['veredito'] ?? null) === 'POSITIVA';

        if (($d['sem_documento'] ?? false) === true) {
            return $this->bloco([
                'status' => 'Positiva',
                'nada_consta' => false,
                'status_consulta' => 'CONCLUIDA',
                'mensagem' => 'O TJMT informou que constam processos e por isso não emite a certidão negativa online. '
                    .'A certidão positiva, com a relação dos processos, sai por pedido pago ao tribunal.',
            ]);
        }

        $quantos = (int) ($d['quantidade_processos'] ?? 0);
        $mensagem = $positiva
            ? 'O TJMT certificou que CONSTAM processos'.($quantos > 0 ? " ({$quantos} processo".($quantos > 1 ? 's' : '').')' : '')
                .'. Cada processo está listado no documento anexo.'
            : 'O TJMT certificou que NADA CONSTA.';

        return $this->bloco(array_filter([
            'status' => $positiva ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $positiva,
            'status_consulta' => 'CONCLUIDA',
            'certidao_codigo' => $d['numero'] ?? null,
            'emissao_data' => $d['data_referencia'] ?? null,
            'data_validade' => $this->validade($d),
            'quantidade_processos' => $positiva ? $quantos : null,
            'comprovante_bytes_base64' => $d['comprovante_bytes_base64'] ?? null,
            'mensagem' => $mensagem,
        ], fn ($v) => $v !== null));
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /**
     * 1º grau: N dias ÚTEIS (`CalendarioForense`); 2º grau: N dias corridos.
     *
     * 🔴 A conta anda ao MEIO-DIA de São Paulo: o `CalendarioForense` converte para o fuso de SP, e
     * uma data à meia-noite UTC cai no dia anterior — 30 úteis a partir de 15/10/2026 davam 28/11
     * (um sábado) em vez de 30/11.
     */
    private function validade(array $d): ?string
    {
        $emissao = DataBr::parse((string) ($d['data_referencia'] ?? ''));
        $dias = (int) ($d['validade_dias'] ?? 0);

        if ($emissao === null || $dias <= 0) {
            return null;
        }

        $data = CarbonImmutable::parse($emissao->toDateString().' 12:00', 'America/Sao_Paulo');

        if (($d['validade_uteis'] ?? false) !== true) {
            return $data->addDays($dias)->format('d/m/Y');
        }

        for ($contados = 0; $contados < $dias;) {
            $data = $data->addDay();
            $contados += CalendarioForense::ehDiaUtil($data) ? 1 : 0;
        }

        return $data->format('d/m/Y');
    }

    private function cpf(array $alvo): string
    {
        return preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cpf'] ?? '')) ?? '';
    }

    private function nascimento(array $alvo): ?string
    {
        return DataBr::parse(trim((string) ($alvo['birthdate'] ?? $alvo['data_nascimento'] ?? '')))?->format('d/m/Y');
    }

    /** @param  array<string, mixed>  $dados */
    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
