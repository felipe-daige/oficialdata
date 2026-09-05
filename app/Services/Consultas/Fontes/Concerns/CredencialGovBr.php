<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Credencial do SOLICITANTE nas origens que exigem login (GOV.BR ou certificado A1 da JUCESP). O
 * login autentica QUEM CONSULTA — o advogado/sistema —, nunca o alvo, que segue vindo em cpf/cnpj.
 *
 * Extraído de `FonteGovBrInfoSimples` quando a ficha da JUCESP apareceu: aquela base estende a de
 * CERTIDÃO (vocabulário Positiva/Negativa) e a ficha societária é fonte de DADO. A credencial é
 * ortogonal ao vocabulário do veredito, então virou trait — sem isso a ficha teria que duplicar a
 * leitura da credencial e a detecção do `620`.
 *
 * ✅ **A migração prevista aqui foi FEITA em 2026-08-28**, exatamente como este docblock desenhou:
 * a troca vive dentro de `credencialOrigem()`, e nenhuma das 13 subclasses nem nenhum `params()`
 * mudou. Hoje o certificado A1 de SISTEMA vem primeiro e o login GOV.BR é o fallback.
 *
 * Falta a variante POR USUÁRIO: trocar a origem do material em `certificadoA1()` pelo certificado
 * do cliente. As subclasses seguem intocadas — é o mesmo ponto único.
 */
trait CredencialGovBr
{
    /**
     * Nome legado, mantido porque os 17 pontos de chamada o usam. Prefira `credencialOrigem()`:
     * desde 2026-08-28 o que volta daqui pode ser o par do CERTIFICADO, não o do GOV.BR.
     *
     * @return array{login_cpf:string,login_senha:string}|array{pkcs12_cert:string,pkcs12_pass:string}
     */
    protected function credencialGovBr(): array
    {
        return $this->credencialOrigem();
    }

    /**
     * O par que autentica QUEM CONSULTA na origem — certificado A1 quando há, login GOV.BR quando
     * não. O alvo nunca passa por aqui: ele segue em `cnpj`/`cpf`.
     *
     * 🔴 **A InfoSimples aceita UM DOS DOIS PARES**, `login_cpf`+`login_senha` OU
     * `pkcs12_cert`+`pkcs12_pass`, e a escolha não é estética: o GOV.BR exige AUTORIZAÇÃO MANUAL
     * uma vez por portal, e até o titular autorizar a origem devolve `620` **faturado** (SEFAZ-MG
     * em 2026-08-28, R$ 0,28; o MTE antes disso). Cada portal novo repete a dança. O certificado
     * autentica direto, sem consentimento — por isso ele vem primeiro quando existe.
     *
     * 🔴 O GOV.BR **fica como fallback, não é descartado**: são dois pares aceitos, e se o
     * certificado vencer ou for recusado, o outro cobre. Descartar um seria trocar uma dependência
     * por outra.
     *
     * ⚠️ O A1 aqui é de SISTEMA e só resolve AUTENTICAÇÃO. Onde a origem entrega dado do TITULAR do
     * certificado (`receita_situacao_fiscal`, via e-CAC), o certificado tem de ser o do próprio
     * cliente — caminho separado, que o clearance já tem em
     * `CertificadoDigitalService::materialParaConsulta()`.
     *
     * Retorna sempre as duas chaves como string — vazias quando ausente, o que mantém `pronta()`
     * em false.
     *
     * @return array{login_cpf:string,login_senha:string}|array{pkcs12_cert:string,pkcs12_pass:string}
     */
    protected function credencialOrigem(): array
    {
        $a1 = $this->certificadoA1();

        return $a1 ?? [
            'login_cpf' => preg_replace('/\D/', '', (string) config('consultas.govbr.login_cpf', '')),
            'login_senha' => (string) config('consultas.govbr.login_senha', ''),
        ];
    }

    /**
     * Material do certificado A1 de sistema, pronto para o corpo da chamada — ou `null` quando não
     * há, e aí o GOV.BR responde.
     *
     * 🔴 **Nasce DESLIGADO** (`CONSULTAS_A1_ATIVO`). O encoding do `pkcs12_cert` (base64 do `.pfx`)
     * roda no clearance desde 2026-07-13 **sem confirmação do fornecedor** e com zero certificados
     * cadastrados — nunca foi exercido de verdade, e lá um fallback silencioso reconsulta sem cert
     * quando é recusado. Ligar 13 fontes sobre isso antes do smoke real é construir sobre areia.
     *
     * ⚠️ O `.pfx` e a senha viajam EM CLARO para a InfoSimples a cada chamada assinada. É o
     * contrato do provedor — não há cofre nem upload prévio nesta API.
     *
     * @return array{pkcs12_cert:string,pkcs12_pass:string}|null
     */
    protected function certificadoA1(): ?array
    {
        if (! config('consultas.certificado_a1.ativo', false)) {
            return null;
        }

        $caminho = trim((string) config('consultas.certificado_a1.caminho', ''));
        $senha = (string) config('consultas.certificado_a1.senha', '');

        if ($caminho === '' || $senha === '') {
            return null;
        }

        try {
            $disco = \Illuminate\Support\Facades\Storage::disk('local');

            if (! $disco->exists($caminho)) {
                // Config ligada apontando para arquivo que não existe é erro de operação, não
                // estado normal: sem o aviso, a fonte cairia calada no GOV.BR e o `620` voltaria
                // sem ninguém entender por quê.
                \Illuminate\Support\Facades\Log::warning('certificado A1 de sistema não encontrado', [
                    'caminho' => $caminho,
                ]);

                return null;
            }

            return [
                'pkcs12_cert' => base64_encode((string) $disco->get($caminho)),
                'pkcs12_pass' => $senha,
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Sem credencial nenhuma a fonte não roda — evita queimar um `608` de login. */
    protected function temCredencialGovBr(): bool
    {
        $cred = $this->credencialOrigem();

        // Serve para os dois pares: o que importa é haver material de autenticação, não qual.
        return ($cred['pkcs12_cert'] ?? '') !== ''
            || (($cred['login_cpf'] ?? '') !== '' && ($cred['login_senha'] ?? '') !== '');
    }

    /**
     * Detecta o `620` de AUTORIZAÇÃO DE PRIMEIRA VEZ: o serviço exige que o titular do login
     * autorize manualmente o acesso 1x (ex.: SIGEF pede login em sigef.incra.gov.br). É acionável
     * pelo usuário — depois de autorizar, a consulta passa. Distinto de um `620` de dado inválido.
     * Confirmado no smoke SIGEF 2026-07-24.
     */
    protected function ehAutorizacaoPendente(array $raw): bool
    {
        $msg = mb_strtolower((string) $this->mensagem($raw));

        return str_contains($msg, 'autorizar') && str_contains($msg, 'gov.br');
    }

    /**
     * `620` DESTA família = autorização de primeira vez pendente no gov.br, e não o `620` genérico
     * ("o órgão recusou e não deve mudar tão cedo"). Aqui existe ação, ela é do usuário e ela
     * resolve: autorizar uma vez no portal e refazer.
     *
     * Implementa `FonteComDiagnostico` — as classes que usam esta trait declaram a interface.
     *
     * ⚠️ Só afirma quando a MENSAGEM da origem confirma (`$raw`): o mesmo `620` também cobre dado
     * inválido, e mandar "vá autorizar no gov.br" quem tem outro problema é o erro-espelho do que
     * esta feature veio consertar. Sem `$raw` — o caso do card, que só guarda o código —, devolve
     * `null` e deixa o global responder. O estado acionável (AUTORIZACAO_PENDENTE, com a URL) é
     * decidido no `normalizar()`, que roda com a resposta inteira em mãos.
     *
     * @param  array<string, mixed>  $raw
     * @return array{rotulo:string,texto:string,responsavel:string}|null
     */
    public function diagnosticoDe(int $codigo, array $raw = []): ?array
    {
        if ($codigo !== 620 || ! $this->ehAutorizacaoPendente($raw)) {
            return null;
        }

        $url = $this->urlAutorizacao($raw);

        return [
            'rotulo' => 'Autorização pendente no GOV.BR',
            'texto' => 'Este serviço exige que o titular do login GOV.BR autorize o acesso uma '
                .'única vez antes da primeira consulta'.($url !== null ? " ({$url})" : '')
                .'. Depois de autorizar, refaça a consulta — aí ela passa. Repetir antes disso '
                .'falha igual e é cobrado.',
            'responsavel' => 'usuario',
        ];
    }

    /**
     * URL de autorização dentro da mensagem (a InfoSimples a inclui entre parênteses), para o card
     * oferecer o link direto. Null quando não houver.
     */
    protected function urlAutorizacao(array $raw): ?string
    {
        if (preg_match('#https?://[^\s)]+#', (string) $this->mensagem($raw), $m)) {
            return $m[0];
        }

        return null;
    }
}
