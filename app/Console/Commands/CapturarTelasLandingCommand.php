<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\VideoDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A metade PHP da receita de captura das telas da landing.
 *
 * ⚠️ Não captura nada sozinho — e não pode. O `chromium` e o `node` vivem no HOST, o artisan roda
 * dentro do `oficialdata-app-1`, e o container não tem nenhum dos dois. Quem orquestra a captura é
 * `scripts/landing-capturas/capturar.sh`, no host; este comando entrega o que só o Laravel sabe
 * fazer: abrir uma sessão autenticada de verdade (cookie criptografado com a APP_KEY) e recolher
 * as sessões que a captura deixa para trás.
 *
 * Fluxo completo, armadilhas e recorte em docs/produtos/landing.md.
 */
class CapturarTelasLandingCommand extends Command
{
    protected $signature = 'landing:captura-sessao
        {--email= : E-mail da conta a fotografar (padrão: a conta demo do seeder)}
        {--visao= : Grava a visão do dashboard antes de fotografar (contador|advogado|imobiliaria)}
        {--limpar : Em vez de abrir sessão, apaga as sessões deixadas pelas capturas}';

    protected $description = 'Abre a sessão autenticada usada pelas capturas da landing (e limpa as que sobraram)';

    /** O seeder de demonstração; é dele que as telas da landing são fotografadas. */
    private const EMAIL_PADRAO = VideoDemoSeeder::EMAIL;

    /** Carimbo do `user_agent` — é por ele que `--limpar` reconhece o que é lixo de captura. */
    private const AGENTE = 'captura-landing';

    public function handle(): int
    {
        if ($this->option('limpar')) {
            $apagadas = DB::table('sessions')
                ->where('user_agent', self::AGENTE)
                ->orWhere('user_agent', 'like', '%HeadlessChrome%')
                ->delete();

            $this->info("Sessões de captura apagadas: {$apagadas}");

            return self::SUCCESS;
        }

        $email = $this->option('email') ?: self::EMAIL_PADRAO;
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("Conta não encontrada: {$email}");
            $this->line('A conta de demonstração sai de: php artisan db:seed --class=VideoDemoSeeder');

            return self::FAILURE;
        }

        // 🔴 A conta real do dono é a de id 1. Fotografar a landing a partir dela põe cliente,
        // documento e valor verdadeiros numa página pública — foi para não depender de
        // anonimização por JS que a conta demo existe.
        if ($user->id === 1) {
            $this->error('Recusado: o usuário 1 é a conta real do dono, não a conta de demonstração.');

            return self::FAILURE;
        }

        if ($visao = $this->option('visao')) {
            if (! in_array($visao, User::VISOES, true)) {
                $this->error('Visão inválida: '.$visao.'. Use uma de: '.implode(', ', User::VISOES));

                return self::FAILURE;
            }

            $user->dashboard_prefs = array_replace((array) $user->dashboard_prefs, ['visao' => $visao]);
            $user->save();
        }

        $id = Str::random(40);
        $guardKey = 'login_web_'.sha1('Illuminate\Auth\SessionGuard');

        DB::table('sessions')->updateOrInsert(['id' => $id], [
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => self::AGENTE,
            'payload' => base64_encode(serialize([
                '_token' => Str::random(40),
                $guardKey => $user->id,
                'password_hash_web' => $user->getAuthPassword(),
            ])),
            'last_activity' => time(),
        ]);

        $nome = config('session.cookie');
        $plain = CookieValuePrefix::create($nome, app('encrypter')->getKey()).$id;

        // Só o cookie no stdout: o script do host lê esta linha direto. Todo o resto vai no stderr
        // pelos helpers do Command, que não poluem a captura.
        $this->getOutput()->writeln(rawurlencode(app('encrypter')->encrypt($plain, false)));

        return self::SUCCESS;
    }
}
