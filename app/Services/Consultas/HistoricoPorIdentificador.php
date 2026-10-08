<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\NomeFonte;

/**
 * "Você já consultou" da etapa Alvos: matrícula, telefone, e-mail ou placa que o usuário JÁ
 * pesquisou, lidos do `_alvo_contexto` dos resultados. Sem tabela própria (medido em 2026-10-06:
 * 31 identificadores no banco todo). docs/produtos/consulta-cnpj/historico-por-identificador.md
 *
 * 🔴 O contexto também guarda o telefone e o e-mail DA PESSOA (dados PF do alvo). Só conta como
 * "consultado" quando o bloco da fonte que pesquisa aquele identificador está no resultado.
 */
class HistoricoPorIdentificador
{
    public const MAX_GRUPOS = 5;

    private const FONTES = [
        'matricula' => ['registradores_matricula', 'registradores_certidao'],
        'telefone' => ['titular_telefone'],
        'email' => ['titular_email'],
        'placa' => ['confirmacao_veicular'],
    ];

    private const CHAVE = [
        'matricula' => 'imovel_matricula',
        'telefone' => 'telefone',
        'email' => 'email',
        'placa' => 'placa',
    ];

    private const DADOS = [
        'matricula' => ['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'],
        'telefone' => ['telefone'],
        'email' => ['email'],
        'placa' => ['placa'],
    ];

    public function __construct(private EntitlementService $entitlements) {}

    /** @return array{tipo: string, valor: string}|null */
    public static function classificar(string $termo): ?array
    {
        $t = trim($termo);
        if ($t === '') {
            return null;
        }
        if (str_contains($t, '@')) {
            $email = mb_strtolower($t);

            return filter_var($email, FILTER_VALIDATE_EMAIL) ? ['tipo' => 'email', 'valor' => $email] : null;
        }
        $placa = strtoupper((string) preg_replace('/[\s-]/', '', $t));
        if (preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $placa)) {
            return ['tipo' => 'placa', 'valor' => $placa];
        }
        if (preg_match('/^[\d.\/\-\s()+]+$/', $t)) {
            $d = (string) preg_replace('/\D/', '', $t);
            if (strlen($d) >= 12 && str_starts_with($d, '55')) {
                $d = substr($d, 2);
            }
            // 0 de tronco ("067…"): 11 ou 12 dígitos começando em 0 viram o DDD + número.
            if ((strlen($d) === 11 || strlen($d) === 12) && str_starts_with($d, '0')) {
                $d = substr($d, 1);
            }
            if (strlen($d) === 10 || strlen($d) === 11) {
                return ['tipo' => 'telefone', 'valor' => $d];
            }

            return $d !== '' && strlen($d) <= 9 ? ['tipo' => 'matricula', 'valor' => $d] : null;
        }
        if (preg_match('/^[A-Za-z0-9.\/-]{1,20}$/', $t) && preg_match('/\d/', $t)) {
            return ['tipo' => 'matricula', 'valor' => strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $t))];
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function buscar(User $user, string $termo): array
    {
        $c = self::classificar($termo);
        if ($c === null) {
            return [];
        }

        $expr = "consulta_resultados.resultado_dados->'_alvo_contexto'->>'".self::CHAVE[$c['tipo']]."'";
        $normalizado = match ($c['tipo']) {
            'email' => "lower(trim({$expr}))",
            'placa' => "upper(regexp_replace({$expr}, '[[:space:]-]', '', 'g'))",
            // DDI 55 e 0 de tronco saem nos dois lados (PHP e SQL), senão "067…" nunca casa.
            'telefone' => "regexp_replace(regexp_replace(regexp_replace({$expr}, '[^0-9]', '', 'g'), '^55([0-9]{10,11})$', '\\1'), '^0([0-9]{10,11})$', '\\1')",
            default => "upper(regexp_replace({$expr}, '[^0-9A-Za-z]', '', 'g'))",
        };

        $retencao = $this->entitlements->retencaoMeses($user);
        $lotes = ConsultaLote::query()
            ->where('user_id', $user->id)
            ->deConsulta()
            ->whereDoesntHave('cliente', fn ($q) => $q->where('is_empresa_propria', true))
            ->when($retencao !== null, fn ($q) => $q->where('consulta_lotes.created_at', '>=', now()->subMonths($retencao)))
            ->select('consulta_lotes.id');

        $linhas = ConsultaResultado::query()
            ->with(['lote:id,created_at', 'participante:id,razao_social', 'cliente:id,nome,razao_social'])
            ->whereIn('consulta_lote_id', $lotes)
            ->whereRaw('jsonb_exists_any(consulta_resultados.resultado_dados, ?::text[])', ['{'.implode(',', self::FONTES[$c['tipo']]).'}'])
            ->whereRaw("{$normalizado} = ?", [$c['valor']])
            ->orderByDesc('consulta_lote_id')
            ->limit(200)
            ->get();

        $grupos = [];
        foreach ($linhas as $r) {
            $ctx = (array) ($r->resultado_dados['_alvo_contexto'] ?? []);
            $dados = array_filter(
                array_intersect_key($ctx, array_flip(self::DADOS[$c['tipo']])),
                fn ($v) => is_string($v) && $v !== '',
            );
            $chave = $c['tipo'].'|'.$c['valor'].'|'.mb_strtoupper(($dados['imovel_cartorio'] ?? '').'|'.($dados['imovel_municipio'] ?? '').'|'.($dados['imovel_uf'] ?? ''));
            if (isset($grupos[$chave])) {
                continue; // ordenado do mais recente: o primeiro de cada grupo vence
            }
            $fonte = collect(self::FONTES[$c['tipo']])->first(fn ($f) => array_key_exists($f, (array) $r->resultado_dados));
            $grupos[$chave] = [
                'tipo' => $c['tipo'],
                'identificador' => $c['valor'],
                'rotulo' => self::rotulo($c['tipo'], $c['valor'], $dados),
                'fonte' => $fonte,
                'fonte_nome' => NomeFonte::de($fonte),
                'consultado_em' => optional($r->lote?->created_at)->toDateString(),
                'lote_id' => (int) $r->consulta_lote_id,
                'alvo_ref' => $r->participante_id ? 'participante:'.$r->participante_id : ($r->cliente_id ? 'cliente:'.$r->cliente_id : null),
                'alvo_nome' => $r->participante?->razao_social ?: ($r->cliente?->razao_social ?: $r->cliente?->nome),
                'dados' => $dados,
            ];
            if (count($grupos) >= self::MAX_GRUPOS) {
                break;
            }
        }

        return array_values($grupos);
    }

    private static function rotulo(string $tipo, string $valor, array $dados): string
    {
        return match ($tipo) {
            'telefone' => 'Telefone '.(strlen($valor) === 11
                ? sprintf('(%s) %s-%s', substr($valor, 0, 2), substr($valor, 2, 5), substr($valor, 7))
                : sprintf('(%s) %s-%s', substr($valor, 0, 2), substr($valor, 2, 4), substr($valor, 6))),
            'email' => 'E-mail '.$valor,
            'placa' => 'Placa '.$valor,
            default => implode(' · ', array_filter([
                'Matrícula '.$valor,
                isset($dados['imovel_cartorio']) ? (ctype_digit($dados['imovel_cartorio']) ? $dados['imovel_cartorio'].'º RI' : $dados['imovel_cartorio']) : null,
                isset($dados['imovel_municipio'])
                    ? mb_convert_case(mb_strtolower($dados['imovel_municipio']), MB_CASE_TITLE).(isset($dados['imovel_uf']) ? '/'.strtoupper($dados['imovel_uf']) : '')
                    : null,
            ])),
        };
    }
}
