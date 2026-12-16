<?php

namespace App\Services\Consultas\Eproc;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TjtoTransporte
{
    private const RAIZ = 'rpa/tjto';

    /**
     * Relogin gov.br medido no livro do robô (57 aceitos): mediana de 76 s, 90% em até 160 s, máximo
     * de 207 s. Passado o teto, o atendente termina sozinho e a próxima tentativa acha a sessão viva.
     */
    private const ESPERA_RELOGIN_S = 240;

    /**
     * Confere a sessão do grau e, caída, faz o atendente relogar (15/12/2026). Chamar antes do
     * primeiro passo de um pedido real: é o único gatilho do relogin, que custa captcha.
     */
    public function garantirSessao(int $grau): bool
    {
        return ($this->requisitar($grau, 'GARANTIR', [], self::ESPERA_RELOGIN_S)['sessao'] ?? false) === true;
    }

    /** O grau atende agora: sessão viva, ou caída com o relogin sob demanda liberado pelo freio. */
    public function disponivel(int $grau): bool
    {
        $d = json_decode((string) Storage::disk('local')->get(self::RAIZ.'/status.json'), true);

        return isset($d['ts']) && abs(time() - (strtotime($d['ts']) ?: 0)) <= 180 && ($d['graus'][$grau] ?? false) === true;
    }

    /**
     * Uma página do emissor de certidões pela aba LOGADA do atendente (ação `PAGINA`). O atendente
     * só aceita os caminhos do emissor (`cj_online`, `cj_online_off`, `cj` e o PDF), segue o
     * redirecionamento e devolve `{http, url, corpo_base64}` (bytes crus; o PHP decodifica).
     *
     * O emissor é lento (envio e PDF passaram de 75 s em 23/11/2026): `$tetoS` é o teto do pedido no
     * atendente (30 a 170 s), e a espera aqui o acompanha.
     *
     * @param  array<string, string>  $campos
     * @return array<string, mixed>|null
     */
    public function pagina(int $grau, string $metodo, string $caminho, array $campos = [], int $tetoS = 170): ?array
    {
        $tetoS = max(30, min(170, $tetoS));

        return $this->requisitar($grau, 'PAGINA', ['metodo' => $metodo, 'caminho' => $caminho, 'campos' => (object) $campos, 'teto_s' => $tetoS], $tetoS + 15);
    }

    public function requisitar(int $grau, string $acao, array $campos = [], int $esperaS = 90): ?array
    {
        if (! $this->disponivel($grau)) {
            return null;
        }
        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ.'/pedidos/'.$id.'.json';
        $resposta = self::RAIZ.'/respostas/'.$id.'.json';
        $disco->put($pedido.'.tmp', json_encode(['id' => $id, 'grau' => $grau, 'acao' => $acao, 'criado_em' => time()] + $campos));
        $disco->move($pedido.'.tmp', $pedido);
        $limite = microtime(true) + $esperaS;
        try {
            do {
                if ($disco->exists($resposta)) {
                    return json_decode((string) $disco->get($resposta), true);
                }
                usleep(200000);
            } while (microtime(true) < $limite);

            return null;
        } finally {
            $disco->delete([$pedido, $resposta]);
        }
    }
}
