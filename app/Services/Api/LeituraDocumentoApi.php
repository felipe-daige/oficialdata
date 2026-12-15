<?php

namespace App\Services\Api;

use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;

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
        $leitura = LeituraMatriculaService::leituraDoArquivo($conta, $arquivo)
            ?? $this->leituras->pedir($dono, null, 'documento', $arquivo);

        return match (true) {
            $leitura->concluida() => ['estado' => 'concluida'] + $this->projetar($leitura),
            // Ilegível ou falha: não se pede de novo a cada consulta. O motivo é técnico e não sai.
            $leitura->semLeitura() => ['estado' => 'indisponivel'],
            default => ['estado' => 'lendo'],
        };
    }

    /** Só o que o cliente lê: sem o trecho copiado do documento nem o caminho do arquivo. @return array<string, mixed> */
    private function projetar(MatriculaLeitura $leitura): array
    {
        $l = (array) $leitura->leitura;
        $so = fn (array $item, array $campos) => array_map(fn ($c) => $item[$c] ?? null, array_combine($campos, $campos));
        $onus = fn (array $o, array $campos) => ['tipo' => LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Ônus'] + $so($o, $campos);

        return [
            'imovel' => $so((array) ($l['imovel'] ?? []), ['matricula', 'endereco']),
            'donos' => array_values(array_map(fn ($d) => $so((array) $d, ['nome', 'documento', 'fracao', 'estado_civil', 'regime_bens', 'ato'])
                + ['falecido' => (bool) ($d['falecido'] ?? false), 'conjuge' => is_array($d['conjuge'] ?? null) ? $so($d['conjuge'], ['nome', 'documento']) : null],
                (array) ($l['proprietarios_atuais'] ?? []))),
            'onus_vigentes' => array_values(array_map(fn ($o) => $onus((array) $o, ['credor', 'valor', 'data', 'ato']), (array) ($l['onus_vigentes'] ?? []))),
            'onus_cancelados' => array_values(array_map(fn ($o) => $onus((array) $o, ['credor', 'ato', 'ato_cancelamento']), (array) ($l['onus_cancelados'] ?? []))),
            'transmissoes' => count((array) ($l['cadeia'] ?? [])),
            'alertas' => array_values(array_map(fn ($a) => $so((array) $a, ['codigo', 'nivel', 'texto', 'atos']), (array) $leitura->alertas)),
            'ressalva' => LeituraMatricula::RESSALVA,
        ];
    }
}
