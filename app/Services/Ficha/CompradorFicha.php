<?php

namespace App\Services\Ficha;

use App\Models\ConsentLog;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Lgpd\ConsentLogService;
use App\Support\Documento;
use App\Support\DocumentoLegal;
use App\Support\Ficha\OrigemFicha;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A conta de quem compra na Ficha sem cadastro. Ninguém é logado: o acesso é o token do pedido.
 *
 * O e-mail não é provado, então só uma conta nascida AQUI é reaproveitada, e sem mudar dado dela.
 * Conta da OficialData recusa: um desconhecido não pode pôr pagamento, saldo ou CPF em conta alheia.
 */
class CompradorFicha
{
    public const ORIGEM = 'ficha';

    public const CADASTRO_GOOGLE = 'google';

    public function __construct(private AccountService $contas, private ConsentLogService $consentimento) {}

    /** @param  array{nome: string, email: string, documento: string, telefone?: ?string}  $dados */
    public function garantir(array $dados, ?string $ip, ?string $userAgent, ?array $origem = null): User
    {
        $email = mb_strtolower(trim($dados['email']));
        $documento = Documento::normalizar($dados['documento']);
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Confira o seu CPF ou CNPJ.');
        }

        $existente = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($existente !== null) {
            if ($existente->origem_cadastro !== self::ORIGEM || $existente->bloqueado_em !== null || $existente->is_admin) {
                throw new RuntimeException('Não conseguimos criar o pedido com estes dados. Use outro e-mail ou fale com a gente pelo e-mail do rodapé.');
            }

            return $existente;
        }

        return DB::transaction(function () use ($dados, $ip, $userAgent, $origem) {
            $user = $this->criarConta($dados, $ip, $userAgent, $origem);
            $this->contas->ensureForOwner($user);

            return $user->fresh();
        });
    }

    /**
     * "Criar conta" com senha. Devolve null se o e-mail já existe (de qualquer marca): a conta que já
     * existe nunca muda por aqui. A conta nasce com o e-mail sem confirmar; a senha só vale depois
     * ({@see LoginFicha::tentar}).
     *
     * @param  array{nome: string, email: string}  $dados
     */
    public function cadastrar(array $dados, string $senha, ?string $ip, ?string $userAgent, ?array $origem = null): ?User
    {
        $email = mb_strtolower(trim($dados['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($dados, $senha, $ip, $userAgent, $origem) {
                $user = $this->criarConta($dados, $ip, $userAgent, $origem);
                $user->forceFill(['password' => Hash::make($senha)])->save();
                $this->contas->ensureForOwner($user);

                return $user->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            return null; // Dois cadastros simultâneos com o mesmo e-mail: o segundo não muda o primeiro.
        }
    }

    /**
     * "Continuar com Google" sem conta: cria a conta da Ficha já com o e-mail confirmado (quem confirmou
     * foi o Google, {@see GoogleFicha::verificar}). A senha fica aleatória: quem quiser senha usa
     * "Esqueci minha senha". Devolve null se o e-mail já existe; quem chama decide se pode entrar nela.
     *
     * @param  array{nome: string, email: string}  $dados
     */
    public function cadastrarPeloGoogle(array $dados, ?string $ip, ?string $userAgent, ?array $origem = null): ?User
    {
        $email = mb_strtolower(trim($dados['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($dados, $ip, $userAgent, $origem) {
                $origem = OrigemFicha::primeiroToque(['cadastro' => self::CADASTRO_GOOGLE], $origem);
                $user = $this->criarConta($dados, $ip, $userAgent, $origem);
                $user->forceFill(['email_verified_at' => now()])->save();
                $this->contas->ensureForOwner($user);

                return $user->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * Cria a conta da Ficha, sem conta própria (`accounts`): quem compra a ganha em `garantir`, e quem
     * entra por convite de equipe vira membro da conta de quem convidou ({@see EquipeFicha::aceitar}).
     *
     * @param  array{nome: string, email: string, documento?: ?string, telefone?: ?string}  $dados
     */
    public function criarConta(array $dados, ?string $ip, ?string $userAgent, ?array $origem = null): User
    {
        $email = mb_strtolower(trim($dados['email']));
        $documento = Documento::normalizar((string) ($dados['documento'] ?? ''));

        return DB::transaction(function () use ($dados, $email, $documento, $ip, $userAgent, $origem) {
            [$nome, $sobrenome] = array_pad(explode(' ', trim((string) preg_replace('/\s+/', ' ', $dados['nome'])), 2), 2, '');

            $user = User::create([
                'name' => $nome,
                'sobrenome' => $sobrenome,
                'email' => $email,
                'telefone' => preg_replace('/\D/', '', (string) ($dados['telefone'] ?? '')),
                'password' => Hash::make(Str::random(64)),
                'empresa' => trim($dados['nome']),
                'persona' => 'imobiliaria',
                'cpf' => $documento === '' || Documento::ehCnpj($documento) ? null : $documento,
                'cnpj' => $documento !== '' && Documento::ehCnpj($documento) ? $documento : null,
                'origem_cadastro' => self::ORIGEM,
                'origem_utm' => $origem,
                'terms_accepted_at' => now(),
                ...collect(DocumentoLegal::slugs())
                    ->mapWithKeys(fn (string $slug) => [DocumentoLegal::colunaVersao($slug) => DocumentoLegal::versao($slug)])->all(),
            ]);
            // Comprou na Ficha: não recebe alerta, resumo nem WhatsApp da OficialData.
            $user->forceFill(['alertas_operacionais' => false, 'alertas_monitoramento' => false,
                'resumo_periodico' => false, 'whatsapp_avisos' => false])->save();

            foreach (DocumentoLegal::slugs() as $slug) {
                $this->consentimento->registrar($user->id, DocumentoLegal::tipoConsent($slug), ConsentLog::ACAO_ACEITE,
                    versao: DocumentoLegal::versao($slug), ip: $ip, userAgent: $userAgent);
            }

            return $user;
        });
    }
}
