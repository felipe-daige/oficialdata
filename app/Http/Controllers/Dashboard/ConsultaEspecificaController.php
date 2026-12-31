<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Services\Consultas\FranquiaCota;
use App\Support\AccountContext;
use App\Support\ConsultaPorAlvo;
use App\Support\Consultas\ContadorCota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Adaptador de uma fonte/um alvo. Preço e execução continuam no motor compartilhado. */
class ConsultaEspecificaController extends Controller
{
    public function matriculas(Request $request, \App\Services\Consultas\MatriculasDaConta $acervo)
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate(['termo' => 'nullable|string|max:40|regex:/^[A-Za-z0-9.\/\- ]*$/', 'pagina' => 'sometimes|integer|min:1|max:1000']);

        return response()->json($acervo->listar(Auth::user(), $dados['termo'] ?? '', $dados['pagina'] ?? 1));
    }

    public function cotar(Request $request, ConsultaController $motor)
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate([
            'fonte' => 'required|in:titular_telefone,titular_email,confirmacao_veicular,registradores_matricula,registradores_certidao',
            'alvo_ref' => ['required_unless:fonte,titular_telefone,titular_email', 'nullable', 'string', 'regex:/^(cliente|participante):[1-9][0-9]*$/'],
            'dados' => 'required|array', 'finalidade_sensivel' => 'nullable|string|max:2000',
        ]);
        // Telefone e e-mail são a própria pergunta: não dependem de um alvo escolhido.
        $campoDireto = ['titular_telefone' => 'telefone', 'titular_email' => 'email', 'confirmacao_veicular' => 'placa'][$dados['fonte']] ?? null;
        if (in_array($campoDireto, ['telefone', 'email'], true)) {
            // Referência de execução provisória do motor; não é associação escolhida pelo usuário.
            $propria = Auth::user()->empresaPropria();
            abort_unless($propria, 422, 'Não foi possível preparar a solicitação.');
            $dados['alvo_ref'] = 'cliente:'.$propria->id;
        }
        [$tipo, $id] = explode(':', $dados['alvo_ref']);
        $modelo = $tipo === 'cliente' ? Cliente::class : Participante::class;
        $alvo = $modelo::where('user_id', Auth::id())->findOrFail($id);
        $cartorial = str_starts_with($dados['fonte'], 'registradores_');
        $regras = $cartorial ? [
            'dados.imovel_matricula' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9.\/\-]+$/'],
            'dados.imovel_uf' => ['required', 'string', \App\Support\Uf::regra()],
            'dados.imovel_municipio' => ['required', 'string', 'max:80', 'regex:/^[\pL\s\'\-]+$/u'],
            'dados.imovel_cartorio' => ['required', 'string', 'regex:/^[1-9]\d{0,2}$/'],
        ] : [
            'finalidade_sensivel' => 'required|string|min:'.(int) config('advocacia.sensivel.finalidade_min', 10).'|max:2000',
            'dados.'.$campoDireto => match ($campoDireto) {
                'telefone' => ['required', 'string', 'max:13', 'regex:/^(?:55)?[1-9]\d{9,10}$/'],
                // O mesmo limite e a mesma regra do motor para `dados_pf.*.email`.
                'email' => ['required', 'string', 'max:120', 'email:rfc'],
                default => ['required', 'string', 'max:8', 'regex:/^[A-Z]{3}\d[A-Z0-9]\d{2}$/'],
            },
        ];
        $request->validate($regras);
        $campos = $campoDireto ? [$campoDireto] : ['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'];
        $contexto = array_intersect_key($dados['dados'], array_flip($campos));
        foreach ($campos as $campo) {
            abort_unless(is_string($contexto[$campo] ?? null) && trim($contexto[$campo]) !== '', 422, 'Preencha todos os dados do serviço.');
        }
        $contexto += ['tipo' => $tipo, 'id' => (int) $id, 'documento' => $alvo->documento, 'tipo_pessoa' => $alvo->tipo_pessoa ?: (strlen($alvo->documento) === 11 ? 'PF' : 'PJ')];
        $pedido = [
            'fontes' => [$dados['fonte']], 'dados_pf' => [$contexto],
            'participante_ids' => $tipo === 'participante' ? [(int) $id] : [],
            'cliente_ids' => $tipo === 'cliente' ? [(int) $id] : [],
            'quantidade' => 1, 'tipos_pessoa' => [$contexto['tipo_pessoa']],
            'finalidade_sensivel' => $dados['finalidade_sensivel'] ?? '',
            'fluxo' => 'alvos', 'frequencia' => 'uma_vez', 'tab_id' => (string) Str::uuid(),
        ];
        $prazo = null;
        if ($cartorial) {
            $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
            abort_unless(in_array($dados['fonte'], $catalogo->chavesDisponiveis(userId: Auth::id()), true), 422, 'Serviço indisponível para esta conta.');
            // Mesma cotação pública da tela Fontes: aquece o preço real, sem emitir ou pagar.
            $requisicaoPreco = Request::create($request->path(), 'GET', [
                'fonte' => $dados['fonte'], 'uf' => $contexto['imovel_uf'],
                'municipio' => $contexto['imovel_municipio'], 'cartorio' => $contexto['imovel_cartorio'],
            ]);
            $requisicaoPreco->setUserResolver(fn () => Auth::user());
            $precoCartorio = $motor->precoCartorio($requisicaoPreco);
            if (! ($precoCartorio->getData(true)['success'] ?? false)) {
                return $precoCartorio;
            }
            $prazo = $precoCartorio->getData(true)['prazo'] ?? null;
        }
        $cotacao = $motor->calcularCustoFontes(Request::create($request->path(), 'POST', $pedido));
        $resposta = $cotacao->getData(true);
        if (! ($resposta['success'] ?? false) || ($resposta['preco_estimado'] ?? false)) {
            return $cotacao;
        }
        $dono = Auth::user()->accountOwner();
        $situacao = app(FranquiaCota::class)->situacao($dono, $dados['fonte']);
        if ($situacao['limite'] > 0 && ($resposta['custo_total_reais'] > 0 || ! empty($resposta['franquia_celulas_cobertas']))) {
            $resposta['cota'] = ContadorCota::de(
                $dono, $situacao['eixo'], $situacao['unidades_necessarias'], (float) $resposta['custo_total_reais'],
                restante: $situacao['restante'], cartorio: $cartorial
            );
        }
        if (! ($resposta['saldo_suficiente'] ?? false)) {
            return response()->json($resposta, $cotacao->status());
        }
        $token = Str::random(48);
        Cache::put($this->chave($token), ['pedido' => $pedido, 'total' => (float) $resposta['custo_total_reais']], now()->addMinutes(10));

        return response()->json($resposta + ['cotacao_token' => $token, 'prazo' => $prazo]);
    }

    public function executar(Request $request, ConsultaController $motor)
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate(['cotacao_token' => 'required|string|size:48|alpha_num']);
        $chave = $this->chave($dados['cotacao_token']);
        $lock = Cache::lock($chave.':lock', 180);
        abort_unless($lock->get(), 409, 'Solicitação em andamento. Recupere a mesma solicitação em instantes.');
        try {
            $cotacao = Cache::get($chave);
            abort_unless($cotacao, 422, 'A cotação expirou. Confira o valor novamente.');
            if (isset($cotacao['resposta'])) {
                return response()->json($cotacao['resposta']);
            }
            $pedido = $cotacao['pedido'];
            // Recupera o lote se a resposta se perdeu, inclusive entre o dispatch e a gravação no cache.
            $lote = ConsultaLote::where('user_id', Auth::id())->where('tab_id', $pedido['tab_id'])->first();
            if ($lote) {
                return response()->json(['success' => true, 'redirect_url' => route('app.consulta.lote.show', ['id' => $lote->id])]);
            }
            // Estado incerto nunca autoriza outro débito. Não liberar automaticamente em timeout.
            abort_if($cotacao['enviado'] ?? false, 409, 'O envio ainda não foi conciliado. Recupere este pedido; não faça outro.');
            $cotacao['enviado'] = true;
            Cache::put($chave, $cotacao, now()->addDay());
            $execucao = Request::create($request->path(), 'POST', $pedido);
            $execucao->attributes->set('consulta_total_confirmado', $cotacao['total']);
            try {
                $resposta = $motor->executarFontes($execucao);
            } catch (\Illuminate\Validation\ValidationException $e) {
                $cotacao['enviado'] = false;
                Cache::put($chave, $cotacao, now()->addMinutes(10));

                return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors(),
                    'pedido_recusado_sem_execucao' => true], 422);
            }
            $corpo = $resposta->getData(true);
            if ($corpo['success'] ?? false) {
                $cotacao['resposta'] = $corpo;
            } elseif ($resposta->getStatusCode() < 500) {
                $cotacao['enviado'] = false;
                $corpo['pedido_recusado_sem_execucao'] = true;
                $resposta->setData($corpo);
            }
            Cache::put($chave, $cotacao, now()->addDay());

            return $resposta;
        } finally {
            $lock->release();
        }
    }

    private function chave(string $token): string
    {
        $ator = app()->bound(AccountContext::class) ? app(AccountContext::class)->actor()->id : Auth::id();

        return 'consulta:especifica:'.Auth::id().':'.$ator.':'.$token;
    }
}
