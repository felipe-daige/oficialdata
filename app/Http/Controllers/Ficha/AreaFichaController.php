<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\FichaPedido;
use App\Models\User;
use App\Rules\DocumentoValido;
use App\Services\Ficha\CompradorFicha;
use App\Services\Ficha\GoogleFicha;
use App\Services\Ficha\LoginFicha;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Ficha\PessoasFicha;
use App\Support\Documento;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\ConsultasDaPessoa;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\FichaDaPessoa;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\OrigemFicha;
use App\Support\Ficha\VitrineConsultas;
use App\Support\Ficha\VitrineRelatorios;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/** Área logada da Ficha: entrar com e-mail e senha, criar conta, criar a senha, sair, Relatórios, Consultas e Meus pedidos. Liga com a venda. */
class AreaFichaController extends Controller
{
    private const RESPOSTA_SENHA = 'Se este e-mail tiver conta na Ficha do Imóvel, enviamos um link para criar a senha. Confira a caixa de entrada e o spam.';

    /** @var array<string, string> */
    private const MENSAGENS = [
        'required' => 'Preencha todos os campos.',
        'email' => 'Confira o seu e-mail.',
        'nome.min' => 'Informe o seu nome.',
        'nome.regex' => 'Escreva o nome com letras, não o número do documento.',
        'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
        'password.confirmed' => 'As duas senhas não são iguais.',
        'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
    ];

    /** Na sessão: o caminho da área a que a pessoa volta depois de entrar (posto por nós, não pela URL). */
    public const DESTINO = 'ficha.destino';

    public function __construct(private LoginFicha $login) {}

    /** Volta à tela em que a pessoa estava: a do link do e-mail, que vale em qualquer aparelho, ou a desta sessão. */
    private function depoisDeEntrar(Request $request, ?string $doLink = null): RedirectResponse
    {
        $daSessao = $request->session()->pull(self::DESTINO);
        $destino = $doLink ?? $daSessao;

        return redirect()->to(MarcaFicha::url(is_string($destino) && str_starts_with($destino, '/app/') ? $destino : '/app'));
    }

    /** A tela em que a pessoa estava, para ir junto no link do e-mail. */
    private function destinoAtual(Request $request): ?string
    {
        $destino = $request->session()->get(self::DESTINO);

        return is_string($destino) ? $destino : null;
    }

    public function entrar(): Response
    {
        $this->exigir();
        if ($this->login->podeEntrar(Auth::user())) {
            return redirect()->to(MarcaFicha::url('/app'));
        }

        return $this->telaComGoogle('ficha.entrar', ['titulo' => 'Entrar | '.MarcaFicha::NOME]);
    }

    public function entrarComSenha(Request $request): RedirectResponse
    {
        $this->exigir();
        $dados = $request->validate(['email' => 'required|email:rfc|max:190', 'password' => 'required|string|max:200'], self::MENSAGENS);
        $resultado = $this->login->tentar($dados['email'], $dados['password'], $this->destinoAtual($request));
        $voltar = redirect()->to(MarcaFicha::url('/entrar'));

        if ($resultado instanceof User) {
            Auth::login($resultado);
            $request->session()->regenerate();

            return $this->depoisDeEntrar($request);
        }
        if ($resultado === 'confirmar') {
            return $voltar->with('status', 'Confirme o seu e-mail para entrar. Enviamos um link para '.mb_strtolower(trim($dados['email'])).'.');
        }

        return $voltar->withErrors(['email' => $resultado === 'freio' ? 'Muitas tentativas. Espere alguns minutos e tente de novo.' : 'E-mail ou senha incorretos.'])
            ->onlyInput('email');
    }

    /**
     * "Continuar com Google": o botão do Google entrega o token na página, que o posta aqui com o CSRF
     * nosso. E-mail novo vira conta da Ficha já confirmada; e-mail de conta da Ficha entra nela (o
     * Google confirmou o e-mail, então também confirma a conta). Conta da OficialData, bloqueada ou
     * admin fora do papel `ficha` recebe a mesma recusa de um token ruim: a tela não diz quem é cliente.
     */
    public function entrarComGoogle(Request $request, GoogleFicha $google, CompradorFicha $compradores): RedirectResponse
    {
        $this->exigir();
        abort_unless(GoogleFicha::ligado(), 404);
        $credencial = (string) $request->validate(['credential' => 'required|string|max:4096'])['credential'];
        $recusa = redirect()->to(MarcaFicha::url('/entrar'))
            ->withErrors(['google' => 'Não deu para entrar com o Google. Tente de novo ou use o e-mail e a senha.']);

        $dados = $google->verificar($credencial);
        if ($dados === null) {
            return $recusa;
        }

        $user = User::whereRaw('lower(email) = ?', [$dados['email']])->first()
            ?? $compradores->cadastrarPeloGoogle($dados, $request->ip(), $request->userAgent(), OrigemFicha::doFormulario($request->input('origem_utm')))
            ?? User::whereRaw('lower(email) = ?', [$dados['email']])->first();
        if (! $this->login->podeEntrar($user)) {
            return $recusa;
        }
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->depoisDeEntrar($request);
    }

    public function criarConta(): Response
    {
        $this->exigir();
        if ($this->login->podeEntrar(Auth::user())) {
            return redirect()->to(MarcaFicha::url('/app'));
        }

        return $this->telaComGoogle('ficha.criar-conta', ['titulo' => 'Criar conta | '.MarcaFicha::NOME]);
    }

    /** A resposta é a mesma com e-mail novo ou que já existe: a tela não diz quem tem conta. */
    public function cadastrar(Request $request, CompradorFicha $compradores): RedirectResponse
    {
        $this->exigir();
        $dados = $request->validate([
            'nome' => 'required|string|min:3|max:120|regex:/\pL/u',
            'email' => 'required|email:rfc|max:190',
            // Uma senha só (com Mostrar) e o aceite na frase sobre o botão: o cadastro registra o aceite
            // dos documentos legais (CompradorFicha::criarConta), como no Google.
            'password' => 'required|string|min:8|max:200',
        ], self::MENSAGENS);
        $email = mb_strtolower(trim($dados['email']));

        $user = $compradores->cadastrar(['nome' => $dados['nome'], 'email' => $email], $dados['password'], $request->ip(), $request->userAgent(), OrigemFicha::doFormulario($request->input('origem_utm')));
        if ($user !== null) {
            $this->login->enviar($user, LoginFicha::CONFIRMAR, $this->destinoAtual($request));
        } else {
            // Já existe: a dona de uma conta da Ficha recebe o link de criar senha; a senha dela não muda.
            $this->login->pedirSenha($email, $this->destinoAtual($request));
        }

        return redirect()->to(MarcaFicha::url('/entrar'))->with('status', 'Enviamos um link para '.$email.'. Abra o e-mail para confirmar a conta e entrar.');
    }

    public function esqueci(): Response
    {
        $this->exigir();

        return $this->tela('ficha.senha', ['titulo' => 'Criar ou trocar a senha | '.MarcaFicha::NOME]);
    }

    public function pedirSenha(Request $request): RedirectResponse
    {
        $this->exigir();
        $dados = $request->validate(['email' => 'required|email:rfc|max:190'], self::MENSAGENS);
        $this->login->pedirSenha($dados['email'], $this->destinoAtual($request));

        return redirect()->to(MarcaFicha::url('/senha'))->with('status', self::RESPOSTA_SENHA);
    }

    /** Abrir o link só mostra a tela: quem abre sozinho (antivírus de e-mail) não gasta nem entra. */
    public function senhaNova(Request $request, string $nonce): Response
    {
        $this->exigir();
        $user = $request->hasValidSignature() ? $this->login->quem($nonce, LoginFicha::SENHA) : null;
        if ($user === null) {
            return $this->senhaInvalida();
        }

        return $this->tela('ficha.senha-nova', ['titulo' => 'Criar a senha | '.MarcaFicha::NOME, 'email' => $user->email, 'acao' => $request->fullUrl()]);
    }

    /** A senha é conferida antes de gastar o link: errar a confirmação não obriga a pedir outro. */
    public function salvarSenha(Request $request, string $nonce): Response
    {
        $this->exigir();
        if (! $request->hasValidSignature() || $this->login->quem($nonce, LoginFicha::SENHA) === null) {
            return $this->senhaInvalida();
        }
        $dados = $request->validate(['password' => 'required|string|min:8|max:200|confirmed'], self::MENSAGENS);
        $destino = $this->login->destino($nonce);
        $user = $this->login->consumir($nonce, LoginFicha::SENHA);
        if ($user === null) {
            return $this->senhaInvalida();
        }

        $user->forceFill(['password' => Hash::make($dados['password'])])->save();
        Auth::login($user);
        $request->session()->regenerate();

        return $this->depoisDeEntrar($request, $destino)->with('status', 'Senha salva. Da próxima vez, entre com o seu e-mail e esta senha.');
    }

    /** Link de confirmação do e-mail: abrir só mostra o botão. */
    public function link(Request $request, string $nonce): Response
    {
        $this->exigir();
        if ($this->login->podeEntrar(Auth::user())) {
            return redirect()->to(MarcaFicha::url('/app'));
        }
        $user = $request->hasValidSignature() ? $this->login->quem($nonce, LoginFicha::CONFIRMAR) : null;
        if ($user === null) {
            return $this->linkInvalido();
        }

        return $this->tela('ficha.entrar-confirmar', ['titulo' => 'Confirmar o e-mail | '.MarcaFicha::NOME,
            'email' => $user->email, 'acao' => $request->fullUrl()]);
    }

    /** O clique no botão (POST com CSRF) gasta o link, confirma o e-mail e entra. */
    public function confirmar(Request $request, string $nonce): Response
    {
        $this->exigir();
        $destino = $this->login->destino($nonce);
        $user = $request->hasValidSignature() ? $this->login->consumir($nonce, LoginFicha::CONFIRMAR) : null;
        if ($user === null) {
            return $this->linkInvalido();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->depoisDeEntrar($request, $destino);
    }

    private function linkInvalido(): Response
    {
        return $this->telaComGoogle('ficha.entrar', ['titulo' => 'Entrar | '.MarcaFicha::NOME,
            'erroLink' => 'Este link já foi usado ou venceu. Entre com o seu e-mail e a senha: se o e-mail ainda não estiver confirmado, enviamos outro link.']);
    }

    private function senhaInvalida(): Response
    {
        return $this->tela('ficha.senha', ['titulo' => 'Criar ou trocar a senha | '.MarcaFicha::NOME,
            'erroLink' => 'Este link já foi usado ou venceu. Peça um novo abaixo.']);
    }

    public function sair(Request $request): RedirectResponse
    {
        $this->exigir();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(MarcaFicha::url('/'));
    }

    /** A entrada da conta: quem nunca pediu vê o que dá para pedir; quem já pediu, os pedidos. */
    public function inicio(Request $request): Response
    {
        $this->exigir();
        $user = Auth::user();
        // O aviso ("Senha salva", "Este link não vale mais") atravessa o desvio.
        $request->session()->reflash();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }
        $pediu = FichaPedido::where('user_id', $user->accountOwner()->id)->exists();

        return redirect()->to(MarcaFicha::url($pediu ? '/app/pedidos' : MarcaFicha::RELATORIOS));
    }

    /** Relatórios (`/app/relatorios`): os seis, cada um com o que confere, os órgãos e o preço. */
    public function relatorios(): Response
    {
        $this->exigir();
        if (! $this->login->podeEntrar(Auth::user())) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        return $this->tela('ficha.area.relatorios', ['titulo' => 'Relatórios | '.MarcaFicha::NOME,
            'relatorios' => VitrineRelatorios::todos(), 'aPartirDe' => VitrineConsultas::aPartirDe()]);
    }

    /** Consultas (`/app/consultas`): certidões, matrícula e pesquisas avulsas, cada uma levando ao pedido que já conhece a conta. */
    public function consultas(Request $request): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }
        // Veio da página da pessoa: as consultas dela sobem e levam a pessoa ao formulário.
        $daPessoa = FichaDaPessoa::escolhida($user, $request->query('pessoa'));
        $documentos = array_values(array_filter(DocumentosFicha::todos(), fn (array $d) => DocumentosFicha::vende($d)));

        return $this->tela('ficha.area.consultas', ['titulo' => 'Consultas | '.MarcaFicha::NOME, 'daPessoa' => $daPessoa,
            'grupos' => VitrineConsultas::grupos($documentos, $daPessoa !== null ? 'pessoa' : null),
            'relatorio' => collect(VitrineRelatorios::todos())->firstWhere('slug', 'posso-comprar')]);
    }

    /** Meus pedidos (`/app/pedidos`): o que espera o cliente e o histórico da conta. Com equipe, todos veem todos, com quem pediu. */
    public function pedidos(AreaFicha $area): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        $daConta = fn () => FichaPedido::with(['autor', 'relatorio', 'pagamento'])->where('user_id', $user->accountOwner()->id)->latest('id');
        $pedidos = $daConta()->simplePaginate(20)->through(fn (FichaPedido $pedido) => $area->cartao($pedido, $user));

        return $this->tela('ficha.area.pedidos', ['titulo' => 'Meus pedidos | '.MarcaFicha::NOME, 'pedidos' => $pedidos,
            // O que espera o Pix ou a aprovação aparece em toda página do histórico.
            'esperando' => $daConta()->whereIn('status', [FichaPedido::AGUARDANDO_PAGAMENTO, FichaPedido::ORCADO])->limit(5)->get()
                ->map(fn (FichaPedido $pedido) => $area->cartao($pedido, $user))->all()]);
    }

    /** Pessoas (`/app/pessoas`, 15/12/2026): quem entrou nos pedidos da conta, com busca e filtro por papel. */
    public function pessoas(Request $request): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }
        $filtro = array_key_exists((string) $request->query('papel'), FichaDaPessoa::FILTROS) ? (string) $request->query('papel') : null;
        $busca = mb_substr(trim((string) $request->query('q', '')), 0, 120);

        return $this->tela('ficha.area.pessoas', ['titulo' => 'Pessoas | '.MarcaFicha::NOME, 'filtro' => $filtro, 'busca' => $busca]
            + FichaDaPessoa::lista($user, $busca, $filtro));
    }

    public function pessoaDoPedido(string $token, int $posicao, PessoasFicha $pessoas): RedirectResponse
    {
        $this->exigir();
        $user = Auth::user();
        abort_unless($this->login->podeEntrar($user), 404);
        $pedido = FichaPedido::where('token', $token)->where('status', FichaPedido::PRONTO)
            ->where('user_id', $user->accountOwner()->id)->firstOrFail();
        $alvo = \App\Support\Ficha\DadosDaPessoa::alvo($pedido, $posicao) ?? abort(404);
        $registro = $pessoas->cadastrar($user, ...$alvo);

        return redirect()->to(MarcaFicha::url('/app/pessoas/'.$registro->id))
            ->with('status', $registro->wasRecentlyCreated ? 'Pessoa cadastrada.' : 'Esta pessoa já estava na sua conta.');
    }

    public function formPessoa(Request $request, ?int $pessoa = null): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }
        $registro = $pessoa === null ? null : (FichaDaPessoa::daConta($user, $pessoa) ?? abort(404));

        return $this->tela('ficha.area.pessoa-form', [
            'titulo' => ($registro ? 'Editar pessoa' : 'Adicionar pessoa').' | '.MarcaFicha::NOME,
            'painel' => $request->boolean('painel'),
            'registro' => $registro,
        ]);
    }

    public function salvarPessoa(Request $request, PessoasFicha $pessoas, ?int $pessoa = null): Response
    {
        $this->exigir();
        $user = Auth::user();
        abort_unless($this->login->podeEntrar($user), 404);
        $registro = $pessoa === null ? null : (FichaDaPessoa::daConta($user, $pessoa) ?? abort(404));
        $documento = $registro?->documento ?? $request->input('documento');
        $cpf = is_string($documento) && Documento::ehCpf($documento);
        $dados = $request->validate([
            'documento' => $registro ? 'prohibited' : ['bail', 'required', 'string', 'max:20', new DocumentoValido],
            'nome' => 'required|string|min:3|max:200|regex:/\pL/u',
            'nascimento' => $cpf ? ['nullable', 'date_format:Y-m-d', 'before:'.now(AreaFicha::FUSO)->toDateString(), 'after_or_equal:1900-01-01'] : 'prohibited',
        ], [
            'documento.required' => 'Informe o CPF ou CNPJ.',
            'nome.required' => 'Informe o nome ou a razão social.',
            'nome.min' => 'Use pelo menos 3 caracteres.',
            'nome.regex' => 'Escreva o nome com letras.',
            'nascimento.*' => 'Confira a data de nascimento.',
        ]);

        $nascimento = $cpf ? ($dados['nascimento'] ?? null) : null;
        if ($registro) {
            $registro->update(['nome' => $dados['nome'], 'nascimento' => $nascimento]);
            $aviso = 'Pessoa atualizada.';
        } else {
            $registro = $pessoas->cadastrar($user, Documento::normalizar($documento), $dados['nome'], $nascimento);
            $aviso = $registro->wasRecentlyCreated ? 'Pessoa cadastrada.' : 'Esta pessoa já estava na sua conta.';
        }

        $url = MarcaFicha::url('/app/pessoas/'.$registro->id);
        $request->session()->flash('status', $aviso);

        return $request->expectsJson() ? response()->json(['url' => $url]) : redirect()->to($url);
    }

    /** A ficha de uma pessoa da conta; de outra conta, 404. */
    public function pessoa(int $pessoa): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }
        $ficha = FichaDaPessoa::ficha($user, $pessoa) ?? abort(404);

        return $this->tela('ficha.area.pessoa', ['titulo' => $ficha['nome'].' | '.MarcaFicha::NOME, 'p' => $ficha]);
    }

    /**
     * Quantas fontes já responderam em cada tema que está sendo consultado, para a página aberta da pessoa. `marca` muda
     * quando chega resultado novo: aí a página busca o conteúdo de novo.
     */
    public function pessoaAndamento(int $pessoa, PedidoFichaService $pedidos): Response
    {
        $this->exigir();
        $user = Auth::user();
        abort_unless($this->login->podeEntrar($user), 404);
        $p = FichaDaPessoa::daConta($user, $pessoa) ?? abort(404);
        $agora = ConsultasDaPessoa::agora($p->aparicoes()->with('pedido')->latest('updated_at')->latest('id')->get(), $p, fn (FichaPedido $x) => $pedidos->andamento($x));

        $resposta = response()->json([
            'temas' => array_map(fn (array $t) => ['feitas' => $t['feitas'], 'total' => $t['total']], $agora),
            // O mesmo andamento por pedido, para o cartão dele em "Onde apareceu": soma os temas que ele consulta nesta pessoa.
            'pedidos' => (object) collect($agora)->groupBy('pedido')->map(fn ($ts) => ['feitas' => $ts->sum('feitas'), 'total' => $ts->every(fn ($t) => $t['total'] !== null) ? $ts->sum('total') : null])->all(),
            // Lida de novo: perguntar o andamento pode ter acabado de trazer o resultado.
            'marca' => FichaDaPessoa::marca($p->aparicoes()->with('pedido')->latest('updated_at')->latest('id')->get()),
        ]);
        $resposta->headers->set('Cache-Control', 'no-store, private');

        return $resposta;
    }

    /** O cliente apaga a pessoa e o que foi guardado dela (dono e equipe); o pedido continua. */
    public function apagarPessoa(int $pessoa): RedirectResponse
    {
        $this->exigir();
        $user = Auth::user();
        abort_unless($this->login->podeEntrar($user) && FichaDaPessoa::apagar($user, $pessoa), 404);

        return redirect()->to(MarcaFicha::url('/app/pessoas'))->with('status', 'Pessoa apagada.');
    }

    public function perfil(\App\Services\Ficha\MarcaImobiliaria $marcas, \App\Services\Ficha\AssinaturaFicha $assinaturas): Response
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        return $this->tela('ficha.area.perfil', [
            'titulo' => 'Meu perfil | '.MarcaFicha::NOME,
            'user' => $user,
            'marca' => $marcas->da($user),
            'marcaLiberada' => $marcas->liberada($user),
            'dono' => ! $assinaturas->dono($user),
        ]);
    }

    public function salvarPerfil(Request $request): RedirectResponse
    {
        $this->exigir();
        $user = Auth::user();
        if (! $this->login->podeEntrar($user)) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }

        $dados = $request->validate([
            'nome' => 'required|string|max:120|regex:/\pL/u',
            'sobrenome' => 'nullable|string|max:120|regex:/\pL/u',
        ], [
            'nome.required' => 'Informe o seu nome.',
            'nome.regex' => 'Escreva o nome com letras, não o número do documento.',
            'sobrenome.regex' => 'Escreva o nome com letras, não o número do documento.',
            'string' => 'Informe um texto válido.',
            'max' => 'Use até 120 caracteres.',
        ]);
        $user->name = $dados['nome'];
        $user->sobrenome = $dados['sobrenome'] ?? '';
        $user->save();

        return redirect()->to(MarcaFicha::url('/app/perfil'))->with('status', 'Perfil atualizado.');
    }

    /** Admin da Ficha (só na instalação independente): os pedidos de todos, com quem pediu e o que pede atenção. */
    private function exigir(): void
    {
        abort_unless((bool) config('app.ficha_compra'), 404);
    }

    /** O link de entrada carrega a assinatura na URL: nada de cache nem Referer. */
    private function tela(string $view, array $dados): Response
    {
        $resposta = response()->view($view, $dados + ['descricao' => 'Área do cliente da Ficha do Imóvel.', 'canonical' => MarcaFicha::url('/'), 'privado' => true]);
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }

    /**
     * Telas com o botão do Google. Com `no-referrer` o navegador não diz ao Google de que site vem o
     * pedido e ele recusa ("origin is not allowed"). `strict-origin-when-cross-origin` manda para
     * fora só a origem, nunca o caminho: o link vencido de `linkInvalido` não vaza.
     */
    private function telaComGoogle(string $view, array $dados): Response
    {
        $resposta = $this->tela($view, $dados);
        $resposta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $resposta;
    }
}
