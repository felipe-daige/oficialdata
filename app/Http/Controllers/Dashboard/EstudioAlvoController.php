<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\Investigacao;
use App\Services\Investigacao\AlvosSemDocumento;
use App\Services\Investigacao\CadastroPessoaEstudio;
use App\Services\Investigacao\ComplementarCnpjEstudio;
use App\Services\Investigacao\DesfazerAlvo;
use App\Services\Monitoramento\LoteColadoCnj;
use App\Support\Investigacao\ReconhecerAlvo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class EstudioAlvoController
{
    private const LIMITE = 500;

    private const ESCOLHA = 'O número pode ser CPF ou celular. Escolha um dos dois para continuar.';

    private const SEM_CADASTRO = [
        'placa' => 'Reconheci uma placa.',
        'telefone' => 'Reconheci um telefone.',
        'email' => 'Reconheci um e-mail.',
        'nome' => 'Reconheci um nome.',
    ];

    public function __construct(
        private EstudioController $estudio,
        private CadastroPessoaEstudio $cadastro,
        private ComplementarCnpjEstudio $empresa,
        private DesfazerAlvo $desfazer,
        private LoteColadoCnj $processos,
    ) {}

    public function reconhecer(Request $request): JsonResponse
    {
        $conta = $this->estudio->conta();
        $this->caso($request, $conta);

        return $this->json(['itens' => $this->itens($request)]);
    }

    public function cadastrar(Request $request): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $this->caso($request, $conta);
        $dados = $request->validate([
            'valor' => 'required|string|max:255',
            'tipo' => 'nullable|string|max:20',
            'nome' => 'nullable|string|max:120',
        ]);
        $alvo = ReconhecerAlvo::reconhecer($dados['valor']);
        if (isset($alvo['erro'])) {
            throw ValidationException::withMessages(['valor' => $alvo['erro']]);
        }

        $tipo = $dados['tipo'] ?? null;
        if (isset($alvo['ambiguo'])) {
            if ($tipo === null) {
                return $this->json($alvo + ['codigo' => 'tipo_ambiguo', 'mensagem' => self::ESCOLHA], 422);
            }
            $alvo = array_column($alvo['candidatos'], null, 'tipo')[$tipo] ?? null;
        }
        if (! $alvo || ($tipo !== null && $tipo !== $alvo['tipo'])) {
            throw ValidationException::withMessages(['tipo' => 'O tipo escolhido não corresponde ao valor. Confira o dado colado.']);
        }

        $tipo = $alvo['tipo'];
        if (isset(self::SEM_CADASTRO[$tipo])) {
            return $this->json($alvo + ['codigo' => 'tipo_sem_cadastro',
                'mensagem' => self::SEM_CADASTRO[$tipo].' Para criar uma ficha, informe o CPF ou CNPJ.'], 422);
        }
        if ($tipo === 'processo') {
            $conferencia = $this->processos->conferir($request->user(), $alvo['valor']);
            $item = $conferencia['itens'][0];

            return $this->json($alvo + [
                'preco' => $conferencia['custo_agora'],
                'custo_mensal_estimado' => $conferencia['custo_mensal_estimado'],
                'grupo' => $item['grupo'],
                'motivo' => $item['motivo'],
            ]);
        }

        $nome = $tipo === 'cpf' ? ($dados['nome'] ?? null) : null;
        $ficha = $this->cadastro->cadastrar($conta, $alvo['valor'], $nome, $caso);
        if ($ficha['criada'] && $tipo === 'cnpj') {
            $ficha += $this->empresa->executar($conta, $ficha['id'], $alvo['valor']);
        }

        return $this->json($ficha + ['tipo' => $tipo], $ficha['criada'] ? 201 : 200);
    }

    public function guardar(Request $request, AlvosSemDocumento $alvos): JsonResponse
    {
        $conta = $this->estudio->conta();
        $dados = $request->validate([
            'tipo' => 'required|string|in:placa,telefone,email,imovel,nome',
            'caso_id' => 'nullable|integer|min:1',
            'apelido' => 'nullable|string|max:120',
            'finalidade' => 'nullable|string|max:2000',
            'pessoa_id' => 'prohibited',
        ] + ($request->input('tipo') === 'imovel' ? [
            'valor' => 'required|array:uf,municipio,cartorio,valor',
            'valor.uf' => 'required|string|size:2',
            'valor.municipio' => 'required|string|max:120',
            'valor.cartorio' => 'required|integer|min:1|max:9999',
            'valor.valor' => 'required|string|max:40',
        ] : ['valor' => 'required|string|max:255']));
        $alvo = $alvos->guardar($conta, $dados);

        return $this->json($alvo, $alvo['criado'] ? 201 : 200);
    }

    public function guardados(Request $request): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $this->caso($request, $conta);
        $dados = $request->validate(['q' => 'nullable|string|max:100', 'antes' => 'nullable|integer|min:1']);

        return $this->json(AlvosSemDocumento::listar($conta, $caso, $dados['q'] ?? '', $dados['antes'] ?? null));
    }

    public function ligar(Request $request, AlvosSemDocumento $alvos, int $alvo): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $request->validate(['caso_id' => 'present|nullable|integer|min:1'])['caso_id'];

        return $this->json($alvos->ligar($conta, $alvo, $caso));
    }

    public function desfazerGuardado(Request $request, int $alvo): Response
    {
        $conta = $this->estudio->conta();
        $token = $request->input('desfazer');
        $this->desfazer->semDocumento($conta, $alvo, is_string($token) ? $token : '');

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    public function conferir(Request $request): JsonResponse
    {
        return $this->processarLista($request, false);
    }

    public function lote(Request $request): JsonResponse
    {
        return $this->processarLista($request, true);
    }

    private function processarLista(Request $request, bool $gravar): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $this->caso($request, $conta);
        $grupos = ['novos' => [], 'existentes' => [], 'invalidos' => [], 'sem_cadastro' => []];
        $documentos = [];
        foreach ($this->itens($request, lote: true) as $item) {
            if (isset($item['erro'])) {
                $grupos['invalidos'][] = $item + ['motivo' => $item['erro']];
            } elseif (in_array($item['tipo'], ['cpf', 'cnpj'], true)) {
                $documentos[] = $item;
            } else {
                $grupos['sem_cadastro'][] = $item;
            }
        }

        $valores = array_column($documentos, 'valor');
        if ($gravar) {
            $fichas = $this->cadastro->lote($conta, $valores, $caso);
        } else {
            $fichas = array_map(fn ($id) => ['id' => $id, 'criada' => false], $this->cadastro->existentes($conta, $valores));
        }
        foreach ($documentos as $item) {
            $ficha = $fichas[$item['valor']] ?? [];
            $grupo = ! $ficha || $ficha['criada'] ? 'novos' : 'existentes';
            $grupos[$grupo][] = $item + $ficha;
        }

        return $this->json($grupos);
    }

    private function itens(Request $request, bool $lote = false): array
    {
        $texto = $request->validate(['texto' => 'required|string|max:150000'])['texto'];
        // Contar antes de deduplicar, inclusive células na mesma linha de uma planilha.
        $linhas = preg_split('/\r\n?|\n/', $texto, self::LIMITE + 1);
        $itens = preg_split('/[\r\n;,\t]+/', $texto, self::LIMITE + 1, PREG_SPLIT_NO_EMPTY);
        if (count($linhas) > self::LIMITE || count($itens) > self::LIMITE) {
            throw ValidationException::withMessages(['texto' => 'Envie até 500 linhas e 500 alvos por vez. Divida a lista e tente de novo.']);
        }
        $lista = ReconhecerAlvo::reconhecerLista($texto, $lote);
        if (! $lista) {
            throw ValidationException::withMessages(['texto' => 'A lista está vazia. Cole ao menos um alvo.']);
        }

        return $lista;
    }

    /** Se a chamada partir de um caso, verificar a conta mesmo nas prévias sem gravação. */
    private function caso(Request $request, int $conta): ?int
    {
        $id = $request->validate(['caso_id' => 'nullable|integer|min:1'])['caso_id'] ?? null;
        if ($id !== null) {
            Investigacao::where('user_id', $conta)->findOrFail($id, ['id']);
        }

        return $id;
    }

    public function desfazer(Request $request, int $pessoa): Response
    {
        $conta = $this->estudio->conta();
        $token = $request->input('desfazer');
        $this->desfazer->executar($conta, $pessoa, is_string($token) ? $token : '');

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    private function json(array $dados, int $status = 200): JsonResponse
    {
        return response()->json($dados, $status)->header('Cache-Control', 'private, no-store');
    }
}
