<?php

namespace App\Services\Consultas\Onr\Mapa;

use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\OnrMapaProvider;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Consulta espacial sem alvo PF/PJ, compra, geocoder, sessão cartorial ou persistência de bens. */
final class BuscaMapa
{
    public function __construct(
        private CatalogoCamadas $catalogo,
        private ProviderResolver $providers,
        private FonteSaudeService $saude,
        private NormalizadorMapa $normalizador,
        private OnrMapaProvider $identidade,
    ) {}

    public function buscar(array $entrada, int $contaId, int $atorId): array
    {
        $this->conferirAcesso($contaId, $atorId);
        $consulta = EntradaMapa::validar($entrada, $this->catalogo);

        return $this->executarComLock($contaId, $atorId, fn () => $this->pagina(
            $consulta, $contaId, $atorId, (string) Str::uuid(), $consulta->dados['camadas'],
        ));
    }

    public function continuar(string $cursor, int $contaId, int $atorId): array
    {
        $this->conferirAcesso($contaId, $atorId);
        if (! preg_match('/^[a-zA-Z0-9]{64}$/D', $cursor)) {
            throw ValidationException::withMessages(['cursor' => 'Continuação inválida ou expirada.']);
        }
        $chave = 'onr_mapa:cursor:'.hash('sha256', $cursor);
        $estado = $this->lerPrivado($chave);
        if ($estado === null || $estado['conta'] !== $contaId || $estado['ator'] !== $atorId
            || $estado['expira'] <= now()->timestamp || ($estado['versao'] ?? null) !== $this->catalogo->versao()) {
            throw ValidationException::withMessages(['cursor' => 'Continuação inválida ou expirada.']);
        }

        return $this->executarComLock($contaId, $atorId, function () use ($estado, $chave, $contaId, $atorId) {
            if (($cache = $this->lerPrivado($chave.':resposta')) !== null) {
                return $cache;
            }
            $consulta = EntradaMapa::validar($estado['entrada'], $this->catalogo);
            $resposta = $this->pagina($consulta, $contaId, $atorId, $estado['consulta_id'],
                [$estado['camada']], $estado['offset'], $estado['pagina'], $estado['expira']);
            // Repetir a mesma continuação lê a mesma página local, sem novo tráfego/voto.
            $this->guardarPrivado($chave.':resposta', $resposta, $estado['expira']);

            return $resposta;
        });
    }

    private function pagina(EntradaMapa $entrada, int $contaId, int $atorId, string $consultaId, array $camadas,
        int $offset = 0, int $pagina = 1, ?int $expira = null): array
    {
        $expira ??= now()->timestamp + min(1800, max(60, (int) config('onr_mapa.cursor_segundos', 600)));
        $inicio = microtime(true);
        $chaveProgresso = 'onr_mapa:consulta:'.$consultaId;
        $progresso = $this->lerPrivado($chaveProgresso);
        if ($pagina > 1 && $progresso === null) {
            throw ValidationException::withMessages(['cursor' => 'Continuação inválida ou expirada.']);
        }
        $progresso ??= ['vistos' => [], 'estados' => [], 'continuacoes' => [], 'avisos' => [], 'consumidas' => 0];
        $vistos = $progresso['vistos'];
        $estados = $progresso['estados'];
        $continuacoes = $progresso['continuacoes'];
        $avisos = $progresso['avisos'];
        $ocorrencias = [];
        foreach ($camadas as $chave) {
            unset($continuacoes[$chave]);
            $camada = $this->catalogo->camada($chave);
            $fonte = 'onr_mapa_'.$chave;
            $slug = 'mapa/'.$chave;
            $restantes = min(200, max(1, (int) config('onr_mapa.max_ocorrencias', 200))) - $progresso['consumidas'];
            $params = ['entrada' => $entrada->dados, 'offset' => $offset, 'prazo' => $inicio + min(25, max(1, (int) config('onr_mapa.deadline', 25))),
                'limite' => min($restantes, max(1, min(200, (int) config('onr_mapa.por_pagina', 50))))];
            $alvo = $this->identidade->identidadeObservacao($slug, $params);
            $motivo = null;
            if ($restantes <= 0) {
                $estados[$chave] = ['status' => 'limitada', 'motivo' => 'limite_consulta', 'truncada' => true];
                $avisos[] = 'Limite de ocorrências da consulta atingido. Refine a área ou os filtros.';

                continue;
            } elseif (microtime(true) - $inicio >= max(1, (int) config('onr_mapa.deadline', 25))) {
                $motivo = 'prazo_global';
            } elseif (! array_key_exists($fonte, $this->saude->estados())) {
                $motivo = 'saude_nao_configurada';
            } elseif (! $this->saude->disponivel($fonte) || $this->saude->emCooldown($fonte, $alvo)) {
                $motivo = 'origem_em_pausa';
            } elseif (Cache::has('onr_mapa:pausa:'.$chave)) {
                $motivo = 'limite_origem';
            }
            if ($motivo !== null) {
                $estados[$chave] = ['status' => 'erro', 'motivo' => $motivo, 'truncada' => false];

                continue;
            }

            // Contexto exclusivo por chamada: nenhuma camada usa o singleton mutável de outro fluxo.
            $custo = new RegistroCustoProvedor;
            $custo->contexto('mapa_imoveis', accountId: $contaId);
            $custo->fonte($fonte);
            try {
                $resposta = $this->providers->resolver('onr_mapa', $custo)->consultar($slug, $params);
            } finally {
                $custo->esquecerContexto();
            }
            if (! in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)) {
                $motivo = $resposta->raw['erro'] ?? 'falha_origem';
                $estados[$chave] = ['status' => 'erro', 'motivo' => $motivo, 'truncada' => false];
                if (in_array($motivo, ['limite_origem', 'credencial_expirada', 'acesso_recusado'], true)) {
                    Cache::put('onr_mapa:pausa:'.$chave, true, 60);
                }

                continue;
            }
            $normalizadas = $this->normalizador->normalizar($camada, $resposta->raw, $entrada);
            $progresso['consumidas'] += $resposta->raw['recebidas'];
            foreach ($normalizadas as $ocorrencia) {
                if (! in_array($ocorrencia['id'], $vistos, true)) {
                    $ocorrencias[] = $ocorrencia;
                    $vistos[] = $ocorrencia['id'];
                }
            }
            $truncada = $resposta->raw['exceededTransferLimit'];
            $estados[$chave] = ['status' => 'concluida', 'truncada' => $truncada, 'pagina' => $pagina];
            if ($truncada) {
                // Página vazia truncada não permite progresso seguro; não gerar loop de cursores.
                if (! $camada['capacidades']['continuacao'] || $resposta->raw['recebidas'] === 0
                    || $pagina >= min(20, (int) config('onr_mapa.max_paginas', 10)) || $resposta->raw['recebidas'] >= $restantes) {
                    $avisos[] = 'Limite de páginas atingido em '.$camada['nome'].'. Refine a área ou os filtros.';
                } else {
                    $cursor = Str::random(64);
                    $this->guardarPrivado('onr_mapa:cursor:'.hash('sha256', $cursor), [
                        'conta' => $contaId, 'ator' => $atorId, 'consulta_id' => $consultaId,
                        'entrada' => $entrada->dados, 'camada' => $chave,
                        'offset' => $offset + $resposta->raw['tamanho_pagina'], 'pagina' => $pagina + 1,
                        'versao' => $this->catalogo->versao(), 'expira' => $expira,
                    ], $expira);
                    $continuacoes[$chave] = $cursor;
                }
            }
        }
        $avisos = array_values(array_unique($avisos));
        $this->guardarPrivado($chaveProgresso, [
            ...$progresso, 'vistos' => $vistos, 'estados' => $estados,
            'continuacoes' => $continuacoes, 'avisos' => $avisos,
        ], $expira);
        $erros = array_keys(array_filter($estados, fn ($e) => $e['status'] === 'erro'));
        $truncada = array_filter($estados, fn ($e) => $e['truncada']) !== [];
        $completa = $erros === [] && ! $truncada;

        return [
            'consulta_id' => $consultaId, 'entrada_confirmada' => $entrada->dados,
            'escopo' => $pagina === 1 ? 'primeira_pagina' : 'continuacao',
            'camadas_solicitadas' => $entrada->dados['camadas'], 'estados' => $estados, 'camadas_com_erro' => $erros,
            'ocorrencias_carregadas' => count($vistos),
            'truncada' => $truncada, 'completa' => $completa,
            'status' => ! $completa ? 'parcial' : ($vistos === [] ? 'vazio' : 'concluida'),
            'continuacoes' => $continuacoes, 'ocorrencias' => $ocorrencias,
            'avisos' => [...$avisos, 'Cobertura parcial das bases publicadas. Resultado não comprova propriedade ou situação registral atual.',
                'As páginas refletem a origem no momento da leitura; registros podem mudar entre páginas.'],
            'custo_externo_reais' => 0, 'emitido_documento' => false,
        ];
    }

    private function conferirAcesso(int $contaId, int $atorId): void
    {
        if ($contaId <= 0 || $atorId <= 0) {
            throw ValidationException::withMessages(['conta' => 'Contexto de conta obrigatório.']);
        }
        if (! config('onr_mapa.ativo', false)) {
            throw new FalhaMapa('integracao_desativada', neutra: true);
        }
    }

    private function executarComLock(int $contaId, int $atorId, \Closure $executar): array
    {
        if (RateLimiter::tooManyAttempts('onr_mapa:conta:'.$contaId, 20)
            || RateLimiter::tooManyAttempts('onr_mapa:global', 200)) {
            throw new FalhaMapa('limite_local', 429, true);
        }
        $lock = Cache::lock('onr_mapa:busca:'.$contaId.':'.$atorId, 120);
        if (! $lock->get()) {
            throw new FalhaMapa('consulta_em_andamento', 409, true);
        }
        try {
            RateLimiter::hit('onr_mapa:conta:'.$contaId, 60);
            RateLimiter::hit('onr_mapa:global', 60);

            return $executar();
        } finally {
            $lock->release();
        }
    }

    private function guardarPrivado(string $chave, array $dados, int $expira): void
    {
        Cache::put($chave, Crypt::encryptString(json_encode($dados, JSON_THROW_ON_ERROR)), max(1, $expira - now()->timestamp));
    }

    private function lerPrivado(string $chave): ?array
    {
        $valor = Cache::get($chave);
        if (! is_string($valor)) {
            return null;
        }
        try {
            return json_decode(Crypt::decryptString($valor), true, 64, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }
    }
}
