<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\HistoricoPorIdentificador;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Services\Investigacao\Cruzamento\ExtratorAtomos;
use App\Support\Bem;
use App\Support\Cnpj;
use App\Support\Documento;
use App\Support\Mapas\EnderecoTexto;
use App\Support\NomeFonte;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A rede do Início lê o histórico da conta numa passagem, sem caminhar um grafo por ficha. */
final class RedeInicioEstudio
{
    public const MAX_ALVOS = 12;

    public const MAX_DESCOBERTAS = 80;

    private const RESULTADOS_POR_ALVO = 60;

    public const MAX_CURSOR = 1320;

    private const ABERTOS = [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO];

    public function __construct(
        private readonly HistoricoPorIdentificador $historico,
        private readonly FichaPessoa $ficha,
        private readonly AchadoEstudio $achados,
        private readonly ExtratorAtomos $extrator,
        private readonly GrafoService $grafo,
    ) {}

    public function ler(User $conta, ?string $desde): array
    {
        $pessoas = DB::table('pessoas')->where('user_id', $conta->id)->where('propria', false)
            ->latest('created_at')->latest('id')->limit(self::MAX_ALVOS)->get(['id', 'nome', 'documento'])
            ->keyBy('documento');
        $alvos = $nos = $fontes = $abertos = [];
        $ultimoResultado = 0;

        if ($pessoas->isNotEmpty()) {
            $docs = $pessoas->keys()->all();
            $abertos = array_fill_keys($this->historico->alvosEmConsultaEstudio($conta, $docs)->pluck('documento')->all(), true);
            foreach ($this->resultados($conta, $docs) as $resultado) {
                $pessoa = $pessoas[$resultado->documento];
                $ultimoResultado = max($ultimoResultado, $resultado->id);
                if (in_array($resultado->lote_status, self::ABERTOS, true)) {
                    $abertos[$resultado->documento] = true;
                }
                foreach ($this->ficha->previasConsulta($conta->id, $resultado, paraCasos: true) as $previa) {
                    $chave = $previa['chave'];
                    $bloco = $previa['bloco'];
                    $fonte = ListaCasosEstudio::chaveVendida($chave);
                    $achado = $this->achados->daFonte($fonte, $bloco, $previa['resumo'], $resultado);
                    if (! ($achado['achou'] ?? false)) {
                        continue;
                    }
                    $ligacao = ['alvo_id' => $pessoa->id, 'lote_id' => $resultado->consulta_lote_id, 'fonte' => $fonte];
                    $fontes[$resultado->consulta_lote_id][$resultado->documento][$fonte] ??= [$achado, $ligacao];
                    $this->registrarAchados($nos, $chave, $bloco, $achado, $ligacao);
                }
            }
            $this->registrarBens($conta, $docs, $fontes, $nos);
        }

        $compartilhados = [];
        foreach ($nos as &$no) {
            ksort($no['ligacoes']);
            $no['ligacoes'] = array_values($no['ligacoes']);
            $no['em_comum'] = count($no['ligacoes']) > 1;
            if ($no['em_comum']) {
                foreach ($no['ligacoes'] as $ligacao) {
                    $compartilhados[$ligacao['alvo_id']] = true;
                }
            }
        }
        unset($no);
        $ordem = fn ($a, $b) => [$b['data'], $a['id']] <=> [$a['data'], $b['id']];
        uasort($nos, $ordem);
        $recente = array_key_first($nos);
        uasort($nos, fn ($a, $b) => [$b['em_comum'], $b['id'] === $recente] <=> [$a['em_comum'], $a['id'] === $recente] ?: $ordem($a, $b));
        $nos = array_slice($nos, 0, self::MAX_DESCOBERTAS, preserve_keys: true);

        foreach ($pessoas as $pessoa) {
            $alvos[] = [
                'id' => $pessoa->id,
                'nome' => $this->rotulo($pessoa->nome ?: Documento::formatar($pessoa->documento)),
                'tipo' => Documento::ehCnpj($pessoa->documento) ? 'PJ' : 'PF',
                'consultando' => isset($abertos[$pessoa->documento]),
                'em_comum' => isset($compartilhados[$pessoa->id]),
            ];
        }

        // A marca de cada nó também vê alterações num resultado existente, novos vínculos
        // e remoções do recorte. O cursor só filtra a resposta já autorizada desta conta.
        $marcas = array_map(fn ($no) => substr(hash('sha256', json_encode([$conta->id, $no], JSON_THROW_ON_ERROR)), 0, 16), $nos);
        $cursor = $ultimoResultado.'.'.implode('', $marcas);
        $vistas = $desde !== null ? array_fill_keys(str_split(Str::after($desde, '.'), 16), true) : [];
        $descobertas = array_values(array_diff_key($nos, array_filter($marcas, fn ($marca) => isset($vistas[$marca]))));
        $visiveis = $desde !== null && $desde !== $cursor ? array_keys($nos) : null;

        return compact('alvos', 'descobertas', 'cursor', 'visiveis', 'recente');
    }

    private function resultados(User $conta, array $docs): iterable
    {
        $doc = HistoricoPorIdentificador::documentoEstudio();
        $ordenadas = $this->historico->resultadosEstudio($conta)
            ->join('consulta_lotes as l', 'l.id', 'r.consulta_lote_id')
            ->whereIn(DB::raw($doc), $docs)
            ->addSelect('r.resultado_dados', 'l.status as lote_status')
            ->selectRaw("$doc as documento, row_number() over (
                partition by $doc order by coalesce(r.consultado_em, r.created_at) desc, r.id desc
            ) posicao");

        return (new \App\Models\ConsultaResultado)->newQuery()->fromSub($ordenadas, 'r')
            ->select('r.id', 'r.consulta_lote_id', 'r.status', 'r.consultado_em', 'r.created_at', 'r.documento', 'r.lote_status')
            ->selectRaw(FichaPessoa::PREVIAS_REDE)
            ->where('r.posicao', '<=', self::RESULTADOS_POR_ALVO)
            ->orderByRaw('coalesce(r.consultado_em, r.created_at) desc, r.id desc')->get();
    }

    private function registrarAchados(array &$nos, string $chave, array $bloco, array $achado, array $ligacao): void
    {
        if (in_array($chave, ['investigativa_cpf', 'cadastro_quod'], true)) {
            $bloco['enderecos'] = $bloco['locais'] ?? [];
            foreach ($this->extrator->extrair($chave, $bloco) as $atomo) {
                if ($atomo->tipo !== 'endereco') {
                    continue;
                }
                $partes = EnderecoMaisProvavel::campos(mb_strtoupper($atomo->valor));
                $identidade = $ligacao['alvo_id'].'|'.$atomo->valor;
                if ($partes !== null && preg_match('/^\d/', $partes['numero'] ?? '')) {
                    $partes['municipio'] = $partes['cidade'];
                    $identidade = (EnderecoTexto::canonico($partes) ?? $identidade)
                        .'|'.$partes['numero'].'|'.Str::ascii($partes['complemento'] ?? '');
                }
                $this->no($nos, 'endereco', $identidade, $atomo->valor, $achado, $ligacao);
            }

            return;
        }
        if ($chave === 'qsa') {
            foreach (array_filter($bloco['socios'] ?? [], 'is_array') as $socio) {
                $no = $this->grafo->noSocioPublicado($socio);
                if ($no === null) {
                    continue;
                }
                $id = $no['documento'] ?: $ligacao['alvo_id'].'|'.$no['id'];
                $this->no($nos, $no['documento'] ? 'empresa' : 'socio', $id, $no['rotulo'], $achado, $ligacao);
            }

            return;
        }
        $tipo = match (true) {
            $achado['rotulo'] === 'Certidão' || AchadoEstudio::ehCertidao($chave) => 'certidao',
            $achado['rotulo'] === 'Processo' || (bool) preg_match('/^(tj|trf|trt|processos_|bndt)/', $chave) => 'processo',
            (bool) preg_match('/^(protestos|pgfn_devedores|pge_.*divida_ativa|cadin_|sefaz_.*cadin|pref_.*(?:cadin|multas))/', $chave) => 'divida',
            default => null,
        };
        if ($tipo !== null) {
            $this->no($nos, $tipo, implode('|', [$ligacao['alvo_id'], $chave, $achado['resumo']]), $achado['resumo'], $achado, $ligacao);
        }
    }

    private function registrarBens(User $conta, array $docs, array $fontes, array &$nos): void
    {
        if ($fontes === []) {
            return;
        }
        $bens = BemEncontrado::doUsuario($conta->id)->whereIn('alvo_documento', $docs)
            ->whereIn('consulta_lote_id', array_keys($fontes))
            ->whereIn('tipo', [...Bem::TIPOS_IMOVEL, Bem::TIPO_VEICULO, Bem::TIPO_EMPRESA])
            ->where(fn ($q) => $q->whereNull('participante_id')->orWhereHas('participante', fn ($p) => $p->where('user_id', $conta->id)))
            ->where(fn ($q) => $q->whereNull('cliente_id')->orWhereHas('cliente', fn ($c) => $c->where('user_id', $conta->id)))
            ->latest('consultado_em')->latest('id')->get();

        foreach ($bens as $bem) {
            $fonte = ListaCasosEstudio::chaveVendida($bem->fonte);
            $origem = $fontes[$bem->consulta_lote_id][$bem->alvo_documento][$fonte] ?? null;
            if ($origem === null) {
                continue;
            }
            [$achado, $ligacao] = $origem;
            $tipo = match ($bem->tipo) {
                Bem::TIPO_VEICULO => 'veiculo',
                Bem::TIPO_EMPRESA => 'empresa',
                default => 'imovel',
            };
            $id = $ligacao['alvo_id'].'|'.$bem->id;
            $rotulo = $bem->descricao ?: Bem::rotuloTipo($bem->tipo);
            if ($tipo === 'empresa' && Documento::ehCnpj($bem->identificador)) {
                $id = Documento::normalizar($bem->identificador);
            }
            if ($tipo === 'imovel' && ($registro = $bem->registro())) {
                $matricula = $registro['matricula'] ?? null;
                $cns = Cnpj::digitos($registro['cns'] ?? null);
                if ($matricula) {
                    $rotulo = 'Matrícula '.$matricula;
                    if (strlen($cns) === 6) {
                        $id = $cns.'|'.(ltrim($matricula, '0') ?: $matricula);
                    }
                }
            }
            if ($tipo === 'veiculo' && $bem->identificador) {
                $rotulo = $bem->identificador;
            }
            $this->no($nos, $tipo, $id, $rotulo, $achado, $ligacao);
        }
    }

    private function no(array &$nos, string $tipo, string $identidade, string $rotulo, array $achado, array $ligacao): void
    {
        $id = substr(hash('sha256', $tipo.'|'.$identidade), 0, 20);
        $data = $achado['data'];
        if (! isset($nos[$id]) || $data > $nos[$id]['data']) {
            $rotulo = $this->rotulo($rotulo);
            $fonte = $ligacao['fonte'];
            $fonteNome = $fonte === 'cadastro_quod' ? 'Quod' : $this->rotulo(NomeFonte::de($fonte));
            $nos[$id] = compact('id', 'tipo', 'rotulo', 'data', 'fonte') + [
                'fonte_nome' => $fonteNome, 'ligacoes' => $nos[$id]['ligacoes'] ?? [],
            ];
        }
        $anterior = $nos[$id]['ligacoes'][$ligacao['alvo_id']] ?? null;
        if ($anterior === null || $data > $anterior['data']) {
            $nos[$id]['ligacoes'][$ligacao['alvo_id']] = $ligacao + ['data' => $data];
        }
    }

    private function rotulo(string $rotulo): string
    {
        return Str::limit(trim(preg_replace('/\s*[·•—–]\s*|\s+-\s+/u', ', ', $rotulo)), 84);
    }
}
