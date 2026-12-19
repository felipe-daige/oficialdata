<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Support\Onr\AnexosOnr;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Leitura por IA inclusa na matrícula e no inteiro teor que o parceiro pediu com `leitura: true` (Ficha do Imóvel,
 * 15/12/2026). O documento nunca espera: fica pronto na hora e a leitura é pedida na primeira consulta depois disso,
 * uma vez só, sem débito (origem `documento`; o custo da IA vai ao ledger de provedores). Contrato em
 * docs/plataforma/api/relatorios.md.
 */
class LeituraDocumentoApi
{
    /** Documentos que o leitor entende. As outras certidões ainda não foram medidas. */
    public const DOCS = ['matricula', 'inteiro-teor'];

    public function __construct(private LeituraMatriculaService $leituras) {}

    /** @return array<string, mixed> `estado`: `lendo`, `concluida` ou `indisponivel` */
    public function de(User $dono, string $arquivo): array
    {
        $conta = (int) $dono->ownedAccount?->id;

        return $this->estado(LeituraMatriculaService::leituraDoArquivo($conta, $arquivo)
            ?? $this->leituras->pedir($dono, null, 'documento', $arquivo));
    }

    /**
     * "Já tenho a matrícula": a leitura do PDF que o parceiro enviou em `/v1/anexos`. O arquivo é copiado para a pasta de
     * documentos da conta, onde o leitor lê; o mesmo PDF devolve a mesma leitura (o hash é a trava).
     *
     * @throws RuntimeException mensagem pronta para o parceiro
     */
    public function pedir(Account $conta, string $anexo): MatriculaLeitura
    {
        $dono = $conta->owner ?? throw new RuntimeException('Conta sem dono.');
        $pdf = AnexosOnr::pdfDaConta($dono, $anexo) ?? throw new RuntimeException('Não achamos este PDF. Envie de novo em /v1/anexos.');
        $copia = 'comprovantes/'.$dono->id.'/leitura-'.$pdf['sha256'].'.pdf';
        $disco = Storage::disk('local');
        if (! $disco->exists($copia)) {
            $disco->put($copia, (string) $disco->get($pdf['arquivo']));
        }

        return LeituraMatriculaService::leituraDoArquivo((int) $conta->id, $copia) ?? $this->leituras->pedir($dono, null, 'documento', $copia);
    }

    public function daConta(Account $conta, int $id): ?MatriculaLeitura
    {
        return MatriculaLeitura::where('account_id', $conta->id)->where('origem', 'documento')->find($id);
    }

    /**
     * No formato de `DocumentosApi::situacao`: lendo = `processando`; sem leitura = `falhou` com tudo devolvido (não houve
     * cartório, o parceiro devolve ao cliente dele).
     *
     * @return array<string, mixed>
     */
    public function situacao(MatriculaLeitura $leitura): array
    {
        $preco = round((float) config('cartorio.leitura_matricula.preco', 14.90), 2);
        $estado = $this->estado($leitura);
        $pronto = $estado['estado'] === 'concluida';

        return ['protocolo' => (string) $leitura->id, 'status' => match ($estado['estado']) {
            'concluida' => 'pronto', 'lendo' => 'processando', 'expirado' => 'expirado', default => 'falhou'
        },
            'motivo' => match ($estado['estado']) {
                'indisponivel' => 'Não conseguimos ler este PDF com segurança. O valor volta inteiro.',
                'expirado' => 'Apagamos o PDF e a leitura '.\App\Support\Onr\PrazoArquivosEnviados::MESES_LEITURA.' meses depois do envio. Envie o PDF de novo para ler outra vez.',
                default => null,
            },
            'devolvido' => $estado['estado'] === 'indisponivel' ? $preco : 0.0, 'devolvido_cartorio' => null, 'preco' => $preco, 'em_conferencia' => false,
            'prazo' => null, 'documento_url' => $pronto ? '/v1/documentos/leitura-matricula/'.$leitura->id.'/arquivo' : null,
            'leitura' => $estado];
    }

    /** @return array<string, mixed> */
    private function estado(MatriculaLeitura $leitura): array
    {
        return match (true) {
            $leitura->concluida() => ['estado' => 'concluida'] + $this->projetar($leitura),
            $leitura->apagada() => ['estado' => 'expirado'],
            // Ilegível ou falha: não se pede de novo a cada consulta. O motivo é técnico e não sai.
            $leitura->semLeitura() => ['estado' => 'indisponivel'],
            default => ['estado' => 'lendo'],
        };
    }

    /**
     * Quem já foi dono, uma vez cada, com a última saída (`ate` e o ato dela), do mais antigo ao mais novo. Quem ainda é
     * dono não entra: casa por documento ou por nome, porque o cartório nem sempre repete o documento.
     *
     * @param  array<string, mixed>  $l
     * @return list<array{nome: ?string, documento: ?string, ate: ?string, ato: ?string}>
     */
    private static function donosAnteriores(array $l): array
    {
        $nome = fn ($p) => trim(preg_replace('/[^A-Z0-9]+/', ' ', mb_strtoupper(\Illuminate\Support\Str::ascii((string) ($p['nome'] ?? '')))) ?? '');
        $mesma = fn (array $a, array $b) => (filled($a['documento'] ?? null) && filled($b['documento'] ?? null))
            ? $a['documento'] === $b['documento'] : $nome($a) !== '' && $nome($a) === $nome($b);
        $atuais = (array) ($l['proprietarios_atuais'] ?? []);
        $saida = [];
        foreach ((array) ($l['cadeia'] ?? []) as $t) {
            foreach ((array) ($t['transmitentes'] ?? []) as $p) {
                $p = (array) $p;
                if (($nome($p) === '' && blank($p['documento'] ?? null)) || array_filter($atuais, fn ($d) => $mesma($p, (array) $d)) !== []) {
                    continue;
                }
                $antes = array_filter($saida, fn ($s) => $mesma($p, $s));
                $saida = array_diff_key($saida, $antes);
                $saida[] = ['nome' => $p['nome'] ?? null, 'documento' => $p['documento'] ?? (array_values($antes)[0]['documento'] ?? null),
                    'ate' => $t['data'] ?? null, 'ato' => $t['ato'] ?? null];
            }
        }

        return array_values($saida);
    }

    /** Máximo do trecho de cada ato que sai na API. */
    private const TRECHO_MAX = 420;

    /**
     * A história do imóvel, ato por ato, na ordem do cartório (16/12/2026): quem vendeu, quem comprou, o ônus e a baixa
     * dele, com o trecho que a leitura copiou. O trecho sai sem CPF nem CNPJ: é de quem aparece na matrícula, e não do
     * cliente.
     *
     * @param  array<string, mixed>  $l
     * @return list<array<string, mixed>>
     */
    public static function atos(array $l): array
    {
        $nomes = fn ($lista) => array_values(array_filter(array_map(fn ($p) => \App\Support\Reports\LaudoImovel::nome(((array) $p)['nome'] ?? null), (array) $lista)));
        $atos = [];
        foreach ((array) ($l['cadeia'] ?? []) as $t) {
            $t = (array) $t;
            $atos[] = ['ato' => $t['ato'] ?? null, 'data' => $t['data'] ?? null, 'tipo' => 'transmissao',
                'titulo' => ($t['forma'] ?? '') === 'outra' ? 'Mudança de dono' : (LeituraMatricula::FORMAS[$t['forma'] ?? ''] ?? 'Mudança de dono'),
                'valor' => \App\Support\Reports\TextoPdf::dinheiro($t['valor'] ?? null), 'de' => $nomes($t['transmitentes'] ?? []), 'para' => $nomes($t['adquirentes'] ?? []),
                'trecho' => self::trecho($t['trecho'] ?? null)];
        }
        // Dono atual sem compra na cadeia (a abertura da matrícula ou a consolidação): o ato que o fez dono entra também.
        $tem = function (?string $ato) use (&$atos) {
            return filled($ato) && in_array($ato, array_column($atos, 'ato'), true);
        };
        foreach ((array) ($l['proprietarios_atuais'] ?? []) as $d) {
            $d = (array) $d;
            if (filled($d['ato'] ?? null) && ! $tem($d['ato'])) {
                $atos[] = ['ato' => $d['ato'], 'data' => $d['data_aquisicao'] ?? null, 'tipo' => 'transmissao',
                    'titulo' => filled($d['forma_aquisicao'] ?? null) ? (LeituraMatricula::FORMAS[$d['forma_aquisicao']] ?? (string) $d['forma_aquisicao']) : 'Mudança de dono',
                    'valor' => null, 'de' => [], 'para' => $nomes([$d]), 'trecho' => self::trecho($d['trecho'] ?? null)];
            }
        }
        $onus = function (array $o, bool $vigente) use (&$atos, $tem) {
            // "outro" é o que não cabe nos tipos: o texto do cartório diz se é uma restrição.
            $nome = ($o['tipo'] ?? '') === 'outro' ? (preg_match('/restri[cç]/iu', ($o['observacao'] ?? '').' '.($o['trecho'] ?? '')) === 1 ? 'Restrição' : 'Outro registro') : (LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Ônus');
            $credor = filled($o['credor'] ?? null) ? \App\Support\Reports\LaudoImovel::nome($o['credor']) : null;
            $atos[] = ['ato' => $o['ato'] ?? null, 'data' => $o['data'] ?? null, 'tipo' => 'onus', 'titulo' => $nome, 'onus' => $o['tipo'] ?? null, 'credor' => $credor,
                'valor' => \App\Support\Reports\TextoPdf::dinheiro($o['valor'] ?? null), 'vigente' => $vigente,
                'baixa_ato' => $vigente ? null : ($o['ato_cancelamento'] ?? null), 'baixa_em' => $vigente ? null : ($o['data_cancelamento'] ?? null),
                'observacao' => self::trecho($o['observacao'] ?? null), 'trecho' => self::trecho($o['trecho'] ?? null)];
            if (! $vigente && filled($o['ato_cancelamento'] ?? null) && ! $tem($o['ato_cancelamento'])) {
                $atos[] = ['ato' => $o['ato_cancelamento'], 'data' => $o['data_cancelamento'] ?? null, 'tipo' => 'baixa', 'titulo' => 'Baixa: '.mb_strtolower($nome),
                    'credor' => $credor, 'baixa_de' => $o['ato'] ?? null, 'valor' => null, 'trecho' => null];
            }
        };
        foreach ((array) ($l['onus_cancelados'] ?? []) as $o) {
            $onus((array) $o, false);
        }
        foreach ((array) ($l['onus_vigentes'] ?? []) as $o) {
            $onus((array) $o, true);
        }

        // "R.-7/28.651" e "AV.04": o número do ato é a ordem do cartório. Sem número, vale a data; no mesmo ato, o dono vem antes.
        $numero = fn (array $a) => preg_match('/(\d+)/', (string) ($a['ato'] ?? ''), $m) === 1 ? (int) $m[1] : null;
        $dia = fn (array $a) => LeituraMatricula::data((string) ($a['data'] ?? ''))?->format('Ymd') ?? '';
        $ordem = ['transmissao' => 0, 'baixa' => 1, 'onus' => 2];
        usort($atos, fn (array $a, array $b) => [$numero($a) ?? 0, $dia($a), $ordem[$a['tipo']]] <=> [$numero($b) ?? 0, $dia($b), $ordem[$b['tipo']]]);

        return $atos;
    }

    private static function trecho(mixed $texto): ?string
    {
        if (! is_string($texto) || trim($texto) === '') {
            return null;
        }
        $limpo = preg_replace(['/\d{2}\.?\d{3}\.?\d{3}\s*\/\s*\d{4}\s*-?\s*\d{2}/', '/\d{3}\s*\.?\s*\d{3}\s*\.?\s*\d{3}\s*-?\s*\d{2}(?!\d)/'], ['(CNPJ)', '(CPF)'], trim((string) preg_replace('/\s+/u', ' ', $texto)));

        return \Illuminate\Support\Str::limit((string) $limpo, self::TRECHO_MAX, '...');
    }

    /** Só o que o cliente lê, sem o caminho do arquivo. @return array<string, mixed> */
    private function projetar(MatriculaLeitura $leitura): array
    {
        $l = (array) $leitura->leitura;
        $so = fn (array $item, array $campos) => array_map(fn ($c) => $item[$c] ?? null, array_combine($campos, $campos));
        $onus = fn (array $o, array $campos) => ['tipo' => LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Ônus'] + $so($o, $campos);

        return [
            'documento' => $so((array) ($l['documento'] ?? []), ['emitido_em', 'validade_dias']),
            'imovel' => $so((array) ($l['imovel'] ?? []), ['matricula', 'endereco', 'cartorio', 'descricao', 'area']),
            'donos' => array_values(array_map(fn ($d) => $so((array) $d, ['nome', 'documento', 'fracao', 'estado_civil', 'regime_bens', 'ato'])
                + ['falecido' => (bool) ($d['falecido'] ?? false), 'conjuge' => is_array($d['conjuge'] ?? null) ? $so($d['conjuge'], ['nome', 'documento']) : null],
                (array) ($l['proprietarios_atuais'] ?? []))),
            'onus_vigentes' => array_values(array_map(fn ($o) => $onus((array) $o, ['credor', 'valor', 'data', 'ato']), (array) ($l['onus_vigentes'] ?? []))),
            'onus_cancelados' => array_values(array_map(fn ($o) => $onus((array) $o, ['credor', 'ato', 'ato_cancelamento']), (array) ($l['onus_cancelados'] ?? []))),
            'transmissoes' => count((array) ($l['cadeia'] ?? [])),
            'donos_anteriores' => self::donosAnteriores($l),
            'atos' => self::atos($l),
            'alertas' => array_values(array_map(fn ($a) => $so((array) $a, ['codigo', 'nivel', 'texto', 'atos']), (array) $leitura->alertas)),
            'ressalva' => LeituraMatricula::RESSALVA,
        ];
    }
}
