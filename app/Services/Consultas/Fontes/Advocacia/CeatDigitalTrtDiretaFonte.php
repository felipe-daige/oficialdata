<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\PjeCertidoes\CeatPjeDocumento;
use App\Services\Consultas\Providers\PjeCertidoesProvider;
use App\Support\Documento;
use App\Support\Egresso\Egresso;

/**
 * Caminho DIRETO da `ceat_trt_digital`: o app de certidões do PJe do próprio TRT em vez da
 * revenda. O cliente compra a CEAT Digital e não sabe por onde saiu — quem troca a instância é o
 * {@see \App\Services\Consultas\CaminhoDiretoResolver}, e só com `pronta()`.
 *
 * Medido em 2026-09-28 ({@see PjeCertidoesProvider}): HTTP + captcha de imagem comprado
 * (~R$ 0,015 contra R$ 0,24 da revenda). 🔴 **É o acervo ELETRÔNICO, e só ele** — a própria
 * certidão imprime "não contempla processos físicos, nem processos arquivados definitivamente".
 * Por isso substitui a `ceat_trt_digital` e NUNCA a `ceat_trt` (física).
 *
 * Cobertura MAIOR que a da vendida: a revenda publica o digital só nos TRTs 2, 7 e 10; aqui vale
 * todo TRT de `consultas.providers.pje_certidoes.trts` (os 24) cujo egresso esteja de pé. Fora deles `aplicavelPara()` é falso e o
 * resolver devolve a vendida — que responde ou fica INDISPONÍVEL sem cobrar, como sempre.
 *
 * Mesmas regras da vendida onde elas vêm do produto: PJ consulta pela RAIZ (grupo econômico) e o
 * TRT sai da UF, em SP do município. Certidão em nome de OUTRO documento é INDETERMINADO.
 */
class CeatDigitalTrtDiretaFonte implements \App\Services\Consultas\Contracts\FonteCertidaoPorParte, Fonte
{
    use \App\Services\Consultas\CertidaoCeatPorParte;

    /** Teto de números gravados no bloco. A contagem segue completa em `total_processos`. */
    public const MAX_PROCESSOS_GRAVADOS = 500;

    /** Título da seção da certidão com a consulta ao Banco Nacional de Devedores Trabalhistas. */
    public const GRUPO_BNDT = 'BNDT';

    public function chave(): string
    {
        return 'ceat_trt_digital_direta';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'pje_certidoes';
    }

    public function slug(): string
    {
        return 'pje-certidoes/ceat';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /** 🔴 O preço é do PRODUTO, não do caminho — lido da chave VENDIDA. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ceat_trt_digital', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Liberação em `advocacia.fontes_publicas_liberadas` + 2Captcha com chave. Fora disso a revenda
     * segue rodando — é também a saída de emergência sem deploy.
     */
    public function pronta(): bool
    {
        return trim((string) config('services.twocaptcha.key', '')) !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $trt = CeatTrtFonte::trtDaJurisdicao($alvo);

        // O egresso do TRT tem de estar de pé: nos 12 que barram o IPv4 da VPS isso é o residencial
        // ligado. Sem ele a direta não se aplica e o resolver devolve a vendida — nunca uma chamada
        // fadada ao 403.
        return in_array(strlen($this->documento($alvo)), [11, 14], true)
            && $trt !== null
            && in_array($trt, PjeCertidoesProvider::trtsAtendidos(), true)
            && Egresso::pronto(PjeCertidoesProvider::ponto($trt));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A CEAT Digital deste alvo não tem caminho direto no TRT competente.';
    }

    public function params(array $alvo): array
    {
        return ['documento' => $this->documento($alvo), 'trt' => CeatTrtFonte::trtDaJurisdicao($alvo)];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'CEAT Digital não solicitada ao TRT.',
            ]);
        }

        if ($status !== 'sucesso') {
            $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $recado !== ''
                    ? $recado
                    : 'O TRT não emitiu a certidão. Isso não diz nada sobre existirem ações. Nada foi cobrado.',
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $veredito = $dados['veredito'] ?? null;
        $naCertidao = (string) ($dados['documento_certidao'] ?? '');
        $consultado = (string) ($dados['documento_consultado'] ?? '');
        $trt = is_int($dados['trt'] ?? null) ? $dados['trt'] : null;

        if (! in_array($veredito, [CeatPjeDocumento::NEGATIVA, CeatPjeDocumento::POSITIVA], true) || $naCertidao === '' || $naCertidao !== $consultado) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'status_consulta' => 'INDETERMINADO',
                'trt' => $trt,
                'mensagem' => $veredito === null
                    ? 'O TRT entregou uma certidão cujo resultado não pôde ser lido. Leia o documento anexo.'
                    : 'O TRT devolveu uma certidão em nome de outro documento. Ela não é apresentada como resultado.',
                'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            ]);
        }

        $negativa = $veredito === CeatPjeDocumento::NEGATIVA;
        // "BNDT" é a consulta da certidão ao cadastro NACIONAL de devedores, não uma vara: somada, dava ao
        // TRT4 53 ações quando ele tinha 1 (lote 1170, 24/11/2026).
        $grupos = (array) ($dados['processos_por_vara'] ?? []);
        $ehBndt = fn (array $g): bool => trim((string) ($g['vara'] ?? '')) === self::GRUPO_BNDT;
        $bndt = array_slice(array_values(array_unique(array_merge(...array_values(array_map(
            fn (array $g) => array_map('strval', (array) ($g['processos'] ?? [])), array_filter($grupos, $ehBndt),
        )) ?: [[]]))), 0, self::MAX_PROCESSOS_GRAVADOS);
        [$porVara, $total] = $this->limitar(array_values(array_filter($grupos, fn (array $g) => ! $ehBndt($g))));
        // O legado DECLARA o total pelo DOCUMENTO; ele vale sobre a contagem da lista, que no TRT1
        // inclui a seção "só pelo nome" (possível homônimo, fora do total).
        $homonimos = (int) ($dados['processos_por_nome'] ?? 0);
        $total = isset($dados['total_declarado']) ? (int) $dados['total_declarado'] : $total;
        $noAcervo = match ($dados['acervo'] ?? 'eletronico') {
            'fisico' => 'no acervo físico',
            'fisico_eletronico' => 'nos acervos físico e eletrônico',
            default => 'no acervo eletrônico (PJe)',
        };
        $numeros = array_merge(...array_values(array_map(fn (array $g) => $g['processos'], $porVara)) ?: [[]]);
        $regional = $trt !== null ? " da {$trt}ª Região" : '';

        return $this->bloco([
            'status' => $negativa ? 'Negativa' : 'Positiva',
            'certidao_codigo' => $dados['certidao_codigo'] ?? null,
            'emissao_data' => $dados['emissao_data'] ?? null,
            // O app do PJe não imprime validade; o sistema legado imprime ("Válida até").
            'data_validade' => $dados['data_validade'] ?? null,
            'certidao_numero' => $dados['certidao_numero'] ?? null,
            'acervo' => $dados['acervo'] ?? 'eletronico',
            'nada_consta' => $negativa,
            'trt' => $trt,
            'total_processos' => $total,
            'processos_cnpj_quantidade' => $total,
            // Só os achados pelo documento: o grupo "só pelo nome" (TRT1) é possível homônimo.
            'processos_cnpj' => array_slice(array_merge(...array_values(array_map(
                fn (array $g) => str_contains($g['vara'], 'homônimo') ? [] : $g['processos'],
                $porVara,
            )) ?: [[]]), 0, 20),
            'processos_por_vara' => $porVara,
            'processos_truncados' => $total + $homonimos > count($numeros),
            'processos_por_nome' => $homonimos,
            'bndt' => $bndt,
            'nomes_associados' => array_values((array) ($dados['nomes_associados'] ?? [])),
            'comprovante' => null,
            'comprovante_bytes_base64' => $dados['comprovante_bytes_base64'] ?? null,
            'mensagem' => ($negativa
                ? "O Tribunal Regional do Trabalho{$regional} certificou que não constam ações trabalhistas {$noAcervo}."
                : "O Tribunal Regional do Trabalho{$regional} certificou {$total} ".($total === 1 ? 'ação trabalhista' : 'ações trabalhistas')." {$noAcervo}"
                    .($total + $homonimos > count($numeros)
                        ? '. Abaixo, as '.count($numeros).' primeiras; a relação completa está no documento anexo.'
                        : ', listadas abaixo.')
                    .($homonimos > 0
                        ? " Outras {$homonimos} aparecem só pela busca por nome e podem ser de homônimo, conferir antes de atribuir ao consultado."
                        : ''))
                    .($bndt !== []
                        ? ' No Banco Nacional de Devedores Trabalhistas (BNDT) '.(count($bndt) === 1 ? 'consta 1 processo' : 'constam '.count($bndt).' processos').', de todo o país.'
                        : ''),
        ]);
    }

    /**
     * Grava no máximo {@see MAX_PROCESSOS_GRAVADOS} números, na ordem da certidão; o total é contado
     * sobre a lista inteira. Medido: a raiz do Banco do Brasil no TRT15 lista 6.576 processos em 249
     * varas — gravados por inteiro, seriam ~150 KB de jsonb por linha. O documento anexo tem tudo.
     *
     * @return array{0: list<array{vara: string, processos: list<string>}>, 1: int}
     */
    private function limitar(array $grupos): array
    {
        $total = 0;
        $resto = self::MAX_PROCESSOS_GRAVADOS;
        $gravados = [];

        foreach ($grupos as $grupo) {
            $processos = array_values(array_filter(array_map('strval', (array) ($grupo['processos'] ?? []))));
            $total += count($processos);

            if ($resto > 0 && $processos !== []) {
                $gravados[] = ['vara' => (string) ($grupo['vara'] ?? ''), 'processos' => array_slice($processos, 0, $resto)];
                $resto -= min($resto, count($processos));
            }
        }

        return [$gravados, $total];
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
