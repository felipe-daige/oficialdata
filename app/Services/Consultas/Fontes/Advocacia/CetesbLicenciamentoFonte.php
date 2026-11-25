<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Support\Documento;

/**
 * Licenciamento ambiental da CETESB (estado de São Paulo), por CNPJ ou CPF, pela consulta pública
 * de solicitações do e-CETESB (desde 24/11/2026; o ASP legado saiu do ar em 20/10/2026).
 *
 * 🔴 **É fonte de DADO, não de veredito.** Ter licenciamento na CETESB é o estado NORMAL de quem
 * opera atividade regulada; a ausência é que pode ser o problema. Tratar como fonte de lista
 * (`Negativa = nada consta` / `Positiva = N ocorrências`) acusaria de irregularidade justamente
 * a empresa em dia, que é o erro do `certidao_tcu` de 2026-07-29 com o sinal invertido. Por isso
 * o contrato é `status_consulta`, como no `pref_sp_ccm`, e nenhum Positiva/Negativa é emitido.
 *
 * 🔴 **Recorte: a base do e-CETESB começa em 07/03/2023** (`COBERTURA_DESDE`). Licença emitida antes
 * pelo sistema SD legado não aparece, então TODO resultado, inclusive o sucesso, diz o recorte. Foi
 * a condição da reabertura (Felipe, 24/11/2026: "vende com o aviso de 03/2023").
 *
 * Também **não é certidão**: o comprovante é nosso. O e-CETESB devolve o link do PDF emitido em cada
 * solicitação (`documento_url`), que fica no dado e no comprovante, não na linha do card.
 *
 * Cobertura: **só o estado de São Paulo.** A consulta é feita mesmo quando o alvo é de fora: a
 * empresa pode ter unidade em SP, e é justamente esse o caso que se quer descobrir.
 *
 * Contrato medido: `docs/provedores/cetesb/cetesb.md`. Origem gratuita, custo de provedor R$ 0.
 */
class CetesbLicenciamentoFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    /** Solicitação mais antiga da base pública do e-CETESB, medida em 24/11/2026. */
    public const COBERTURA_DESDE = '2023-03-07';

    private const RECORTE = 'A consulta cobre as solicitações registradas no e-CETESB, o sistema de '
        .'licenciamento da CETESB, desde março de 2023; licenças e processos anteriores a essa data não '
        .'aparecem aqui.';

    public function chave(): string
    {
        return 'cetesb_licenciamento';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'cetesb';
    }

    public function slug(): string
    {
        return 'cetesb/licenciamento';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [
            'documento' => Documento::normalizar(
                (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''),
            ),
        ];
    }

    /**
     * O e-CETESB TEM filtro por CPF (`cpf`, medido em 24/11/2026: aceito, com e sem máscara). O que
     * falta é um CPF real COM solicitação para provar o positivo PF; até lá o gate
     * `cetesb_licenciamento_pf` segue fechado e a fonte vende para PJ.
     */
    public function aceitaPessoa(): array
    {
        return in_array('cetesb_licenciamento_pf', (array) config('advocacia.fontes_pf_liberadas', []), true)
            ? ['PF', 'PJ']
            : ['PJ'];
    }

    /**
     * O comprovante é nosso, com estas colunas.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'solicitacao' => 'Solicitação',
            'data' => 'Enviada em',
            'objeto' => 'Objeto',
            'situacao' => 'Situação',
            'desde' => 'Desde',
            'validade' => 'Validade',
            'processo' => 'Processo',
            'documento' => 'Documento',
            'empreendimento' => 'Empreendimento',
            'municipio' => 'Município',
            'endereco' => 'Endereço',
            'agencia' => 'Agência',
            'cadastro' => 'Cadastro CETESB',
            'documento_url' => 'PDF na CETESB',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cetesb_licenciamento', 1.00);
    }

    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    /**
     * 🔴 DV conferido aqui: a origem devolve `200` com zero para documento inválido, e esse zero
     * viraria "nada consta" cobrado.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return Documento::valido($this->params($alvo)['documento']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta da CETESB precisa de um CNPJ ou CPF válido do consultado.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);
            $total = max((int) ($raw['total_solicitacoes'] ?? 0), count($registros));

            return $this->bloco([
                'status_consulta' => 'SUCESSO',
                'total_solicitacoes' => $total,
                'registros' => $registros,
                'solicitacoes_omitidas' => max(0, $total - count($registros)),
                'fichas_omitidas' => $this->contar($raw, '_ficha_omitida'),
                'fichas_indisponiveis' => $this->contar($raw, '_ficha_indisponivel'),
                'cobertura_desde' => self::COBERTURA_DESDE,
                'mensagem' => $this->resumo($raw, $total, count($registros)),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status_consulta' => 'NAO_ENCONTRADO',
                'total_solicitacoes' => 0,
                'registros' => [],
                'cobertura_desde' => self::COBERTURA_DESDE,
                // Texto deliberadamente descritivo: NÃO afirma regularidade. Não constar pode
                // significar atividade não sujeita a licença, licença anterior a 2023, ou o contrário.
                'mensagem' => 'Nenhuma solicitação deste documento consta no e-CETESB desde março de 2023. '
                    .'Licenças e processos anteriores a essa data não aparecem nesta consulta. '
                    .'A consulta cobre apenas o estado de São Paulo e não atesta regularidade ambiental.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        // retry/fatal/erro_participante ficam na trilha `_fontes_erro` do job.
        return [];
    }

    /**
     * Uma linha por solicitação, lista + ficha achatadas: `blocoConsultaPublica` lê `registros[]`
     * plano. Aninhado, o presenter cairia no `blocoCertidao` e descartaria tudo.
     *
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica`, e a
     * chave não pode colidir com rótulo de outra fonte: `unidade` e `cadastro_cetesb` já foram
     * sobrescritos lá ("Unidade geotécnica", "Consta na CETESB"). `cadastro` e `documento_url`
     * ficam SEM rótulo de propósito: entram no comprovante e no dado, não na linha do card.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['solicitacoes'] ?? []) as $item) {
            $item = (array) $item;
            $ficha = (array) ($item['_ficha'] ?? []);
            $local = is_array($ficha['venture'] ?? null) ? $ficha['venture'] : (array) ($ficha['property'] ?? []);
            $endereco = (array) ($local['address'] ?? []);

            $linha = [
                'solicitacao' => $item['requisitionNumber'] ?? $item['id'] ?? null,
                'data' => $item['submittedAt'] ?? null,
                'objeto' => $this->objeto($item),
                'situacao' => $item['status'] ?? $ficha['status'] ?? null,
                'desde' => $ficha['statusUpdateAt'] ?? null,
                'validade' => $ficha['expirationAt'] ?? null,
                'processo' => $item['numEAmbiente'] ?? $ficha['procedureNumber'] ?? null,
                'documento' => $ficha['documentNumber'] ?? null,
                'empreendimento' => $local['name'] ?? $item['empreendimentoNome'] ?? $item['propriedadeNome'] ?? null,
                'municipio' => $endereco['cityName'] ?? $ficha['ventureCity'] ?? null,
                'endereco' => $this->endereco($endereco),
                'agencia' => $ficha['department'] ?? null,
                'cadastro' => $ficha['registerCetesb'] ?? $local['registrationNumber'] ?? null,
                'documento_url' => $this->pdfEmitido($ficha),
            ];

            if (! empty($item['_ficha_omitida'])) {
                $linha['detalhe'] = 'Detalhamento não aberto (limite da consulta)';
            } elseif (! empty($item['_ficha_indisponivel'])) {
                $linha['detalhe'] = 'Detalhamento indisponível na origem';
            }

            // Espaço colapsado: a origem junta objetos relacionados com ",  ".
            $linhas[] = array_map(
                fn ($v) => trim((string) preg_replace('/\s+/u', ' ', (string) $v)),
                array_filter($linha, fn ($v) => is_scalar($v) && trim((string) $v) !== ''),
            );
        }

        return $linhas;
    }

    private function objeto(array $item): ?string
    {
        $principal = trim((string) ($item['object'] ?? ''));
        $relacionados = trim((string) ($item['relatedObjects'] ?? ''));

        $partes = array_filter([$principal, $relacionados], fn ($v) => $v !== '');

        return $partes === [] ? null : implode('; ', $partes);
    }

    /** Logradouro, bairro e CEP numa coluna só. Telefone do empreendimento nunca entra. */
    private function endereco(array $endereco): ?string
    {
        $cep = preg_replace('/\D/', '', (string) ($endereco['cep'] ?? ''));

        $partes = array_filter([
            trim(((string) ($endereco['street'] ?? '')).' '.((string) ($endereco['number'] ?? ''))),
            trim((string) ($endereco['neighborhood'] ?? '')),
            strlen($cep) === 8 ? substr($cep, 0, 5).'-'.substr($cep, 5) : $cep,
        ], fn ($v) => $v !== '');

        return $partes === [] ? null : implode(' · ', $partes);
    }

    private function pdfEmitido(array $ficha): ?string
    {
        foreach ((array) ($ficha['documents'] ?? []) as $doc) {
            $doc = (array) $doc;
            $link = (string) ($doc['link'] ?? '');
            if (! empty($doc['issued']) && str_starts_with($link, 'https://')) {
                return $link;
            }
        }

        return null;
    }

    private function contar(array $raw, string $marcador): int
    {
        return count(array_filter(
            (array) ($raw['solicitacoes'] ?? []),
            fn ($s) => ! empty(((array) $s)[$marcador]),
        ));
    }

    private function resumo(array $raw, int $total, int $listadas): string
    {
        $texto = $total === 1
            ? '1 solicitação no licenciamento da CETESB.'
            : "{$total} solicitações no licenciamento da CETESB.";

        if ($total > $listadas) {
            $fora = $total - $listadas;
            $texto .= " Listadas as {$listadas} mais recentes; {$fora} ficaram de fora por limite da consulta.";
        }

        $omitidas = $this->contar($raw, '_ficha_omitida');
        if ($omitidas > 0) {
            $texto .= " O detalhamento de {$omitidas} solicitação(ões) não foi aberto por limite da consulta.";
        }

        return $texto.' '.self::RECORTE;
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
