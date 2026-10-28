<?php

namespace App\Services\Rfb;

use App\Support\Cnpj;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Pergunta inversa do cadastro de CNPJ: **em que empresas este CPF/CNPJ é sócio?**
 *
 * É a única razão de o dump existir. O caminho direto (CNPJ → dados, QSA incluso) já é atendido de
 * graça pela minhareceita; o inverso nenhuma origem gratuita responde, e as pagas cobram por alvo.
 *
 * ## O que sai daqui é INDÍCIO, e o motivo é a máscara
 *
 * O CPF do sócio vem mascarado na origem (`***342537**`: os 6 dígitos do meio). Como só existem
 * 10^6 máscaras possíveis para ~20 milhões de sócios PF, a máscara sozinha aponta dezenas de
 * pessoas — medido no shard 9 de 2026-08 (1/10 da base): média de 2,5 nomes distintos por máscara,
 * p99 de 9, máximo de 20. Por isso **nome é obrigatório** na busca por CPF, e por isso o resultado
 * nunca é `CONFIRMADO`: 97,5% dos nomes ocorrem sob uma única máscara, mas o resto são os
 * `JOSE CARLOS DA SILVA` da vida (171 máscaras distintas no mesmo shard).
 *
 * Sócio **PJ** não tem esse problema: o CNPJ vem inteiro, e a cadeia holding → operacional é exata.
 *
 * ## Saída datada
 *
 * O arquivo da RFB não tem data de saída — quem sai some do mês seguinte. As saídas vêm de
 * `rfb_socio_evento`, apurado no diff entre snapshots (ver `SincronizacaoSocios`), com resolução
 * mensal: `saida_detectada_em` é a competência em que a linha sumiu, não o dia do arquivamento na
 * junta.
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md §11.4
 */
class ParticipacaoSocietaria
{
    /**
     * Máscara da RFB para um CPF: os 6 dígitos do meio, o resto escondido.
     *
     * Aceita o CPF com ou sem pontuação; devolve null quando não são 11 dígitos, e é o chamador que
     * decide o que fazer com isso (o que NÃO se faz é buscar sem máscara).
     */
    public static function mascara(string $cpf): ?string
    {
        $digitos = preg_replace('/\D/', '', $cpf) ?? '';

        return strlen($digitos) === 11 ? '***'.substr($digitos, 3, 6).'**' : null;
    }

    /**
     * Normaliza a forma pública do CPF no dump da RFB.
     *
     * Aceita tanto `***342537**` quanto a apresentação pontuada `***.342.537-**`, mas exige que o
     * usuário tenha realmente informado uma máscara. Seis dígitos soltos não viram CPF parcial por
     * acidente: podem ser qualquer outro identificador digitado no campo de abertura.
     */
    public static function normalizarMascara(string $valor): ?string
    {
        $valor = trim($valor);

        if (! str_contains($valor, '*')) {
            return null;
        }

        $digitos = preg_replace('/\D/', '', $valor) ?? '';

        return strlen($digitos) === 6 ? '***'.$digitos.'**' : null;
    }

    /**
     * A base está carregada? Sem view publicada, a fonte não roda (e não cobra).
     *
     * Banco fora do ar responde `false`, não exceção: indisponibilidade da NOSSA base é motivo
     * para a fonte não aparecer no catálogo, nunca para derrubar a montagem de um kit de 5 fontes.
     *
     * 🔴 Pergunta se há LINHA, não se a view existe. As tabelas de carga são `unlogged` e a
     * recuperação de crash do Postgres as TRUNCA sem tocar na view: em 2026-10-24 uma parada suja
     * zerou os 28,5 milhões de sócios, `to_regclass` seguiu respondendo "existe", e a fonte
     * devolveu "Nenhuma participação societária encontrada no quadro da Receita Federal" — com
     * comprovante arquivado e cobrança, porque `nao_encontrado` é resposta. Falso negativo
     * assinado por nós num produto de litígio. `exists` para na primeira linha: é instantâneo
     * mesmo com a base cheia, e `pronta()` ainda tem o cache de 5 minutos por cima.
     */
    public function disponivel(): bool
    {
        $forcado = config('rfb.disponivel_forcado');

        if ($forcado !== null) {
            return (bool) $forcado;
        }

        try {
            return (bool) (DB::connection('rfb')
                ->selectOne('select exists(select 1 from socios) as tem')
                ->tem ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    public function competencia(): ?string
    {
        $carga = DB::connection('rfb')->table('rfb_carga')
            ->whereNotNull('terminada_em')
            ->whereNull('erro')
            ->orderByDesc('id')
            ->first();

        return $carga->competencia ?? null;
    }

    /**
     * @param  string  $documento  CPF (11) ou CNPJ (14) do alvo
     * @param  string|null  $nome  obrigatório para CPF — sem ele a máscara aponta dezenas de pessoas
     * @return array{
     *     status: string, competencia: ?string, confianca: string,
     *     ativas: list<array<string,mixed>>, encerradas: list<array<string,mixed>>
     * }
     */
    public function buscar(string $documento, ?string $nome = null): array
    {
        $digitos = Documento::normalizar($documento) ?? '';
        $nomeCanonico = $nome === null ? null : NomeCanonico::normalizar($nome);

        if (! $this->disponivel()) {
            return $this->vazio('base_indisponivel');
        }

        if (strlen($digitos) === 14) {
            $doc = $digitos;
            $nomeCanonico = null;             // CNPJ é chave exata: filtrar por nome só erraria
        } elseif (strlen($digitos) === 11) {
            $doc = self::mascara($digitos);

            if ($nomeCanonico === null || $nomeCanonico === '') {
                return $this->vazio('nome_obrigatorio');
            }
        } else {
            return $this->vazio('documento_invalido');
        }

        return $this->buscarPorChave($doc, $nomeCanonico);
    }

    /**
     * Busca uma pessoa que a própria origem só publicou como máscara + nome.
     *
     * Este caminho existe para o alvo provisório do canvas de investigação. Não reconstrói CPF,
     * não cria `Participante` e mantém o mesmo teto de confiança de `buscar()`: tudo o que retorna
     * continua sendo `INDICIO`. O nome é obrigatório porque a máscara isolada agrega pessoas
     * diferentes.
     */
    public function buscarPorMascara(string $mascara, string $nome): array
    {
        $mascara = self::normalizarMascara($mascara);
        $nomeCanonico = NomeCanonico::normalizar($nome);

        if (! $this->disponivel()) {
            return $this->vazio('base_indisponivel');
        }

        if ($mascara === null) {
            return $this->vazio('documento_invalido');
        }

        if ($nomeCanonico === '') {
            return $this->vazio('nome_obrigatorio');
        }

        return $this->buscarPorChave($mascara, $nomeCanonico);
    }

    /**
     * Empresas cuja RAZÃO SOCIAL bate exatamente com o texto procurado.
     *
     * A busca reversa por nome empresarial não existe em provedor nenhum que a plataforma compra:
     * InfoSimples e DirectData recebem CNPJ, e o bot só resolve pessoa. O que temos é este dump —
     * e aqui ele funciona por um detalhe do layout da RFB: quando o sócio é PESSOA JURÍDICA
     * (`ident_socio = 1`), `nome_socio` é a razão social dela e `doc_socio` é o **CNPJ inteiro**,
     * sem máscara. Procurar pelo nome devolve, portanto, o documento de verdade.
     *
     * 🔴 **A cobertura é PARCIAL, e a tela precisa dizer isso.** Só aparece aqui a empresa que é
     * sócia de outra — holding, empresa de grupo, controladora. Empresa que não participa de
     * ninguém não está no arquivo de sócios, e a busca devolve vazio sem que isso signifique que
     * ela não existe.
     *
     * ⚠️ **Custa uma varredura.** O snapshot tem 28 M linhas / 2,76 GB e é indexado só por
     * `doc_socio` — medido em 2026-08-26: 2,91 s para um nome comum. Cabe num botão explícito com
     * indicador de espera; **não** cabe em busca-viva por tecla. Se virar caminho quente, o índice
     * em `nome_socio` (~1,5 GB, mais minutos na carga mensal) entra com número de uso na mão.
     *
     * @return array{status: string, competencia: ?string, empresas: list<array{cnpj: string, razao_social: string}>}
     */
    public function buscarEmpresasPorRazaoSocial(string $razaoSocial, int $limite = 25): array
    {
        $canonico = NomeCanonico::normalizar($razaoSocial);

        if (! $this->disponivel()) {
            return ['status' => 'base_indisponivel', 'competencia' => null, 'empresas' => []];
        }

        // Duas palavras, como no comando de nome do bot: uma só devolveria meio país e a varredura
        // de 2,9 s sairia carregando lixo.
        if ($canonico === '' || count(array_filter(explode(' ', $canonico))) < 2) {
            return ['status' => 'nome_obrigatorio', 'competencia' => null, 'empresas' => []];
        }

        $linhas = DB::connection('rfb')->table('socios')
            ->select('doc_socio', 'nome_socio')
            ->where('ident_socio', '1')
            ->where('nome_socio', $canonico)
            ->limit($limite)
            ->get();

        $empresas = [];

        foreach ($linhas as $linha) {
            $cnpj = Documento::normalizar((string) $linha->doc_socio) ?? '';

            // A mesma empresa é sócia de várias: a chave é o CNPJ, não a linha.
            if (strlen($cnpj) === 14 && Cnpj::valido($cnpj) && ! isset($empresas[$cnpj])) {
                $empresas[$cnpj] = [
                    'cnpj' => $cnpj,
                    'razao_social' => (string) $linha->nome_socio,
                ];
            }
        }

        return [
            'status' => $empresas === [] ? 'nada_consta' : 'encontrado',
            'competencia' => $this->competencia(),
            'empresas' => array_values($empresas),
        ];
    }

    /**
     * @return array{
     *     status: string, competencia: ?string, confianca: string,
     *     ativas: list<array<string,mixed>>, encerradas: list<array<string,mixed>>
     * }
     */
    private function buscarPorChave(string $doc, ?string $nomeCanonico): array
    {

        $ativas = $this->linhasAtivas($doc, $nomeCanonico);
        $encerradas = $this->linhasEncerradas($doc, $nomeCanonico, array_column($ativas, 'cnpj_basico'));

        return [
            'status' => $ativas === [] && $encerradas === [] ? 'nada_consta' : 'encontrado',
            'competencia' => $this->competencia(),
            'confianca' => (string) config('rfb.confianca', 'INDICIO'),
            'ativas' => $ativas,
            'encerradas' => $encerradas,
        ];
    }

    /** @return list<array<string,mixed>> */
    private function linhasAtivas(string $doc, ?string $nome): array
    {
        $query = DB::connection('rfb')->table('socios')
            ->select('cnpj_basico', 'ident_socio', 'nome_socio', 'qualificacao', 'data_entrada', 'faixa_etaria')
            ->where('doc_socio', $doc);

        if ($nome !== null) {
            $query->where('nome_socio', $nome);
        }

        // Teto: quem tem centenas de participações existe (medido: máximo de 372 no shard 9) e é
        // justamente o perfil de interesse, mas a tela não é lista infinita e o jsonb do resultado
        // não pode virar megabytes. O corte é declarado no retorno, não escondido.
        $linhas = $query->orderBy('data_entrada')->limit(200)->get();

        return $linhas->map(fn ($l) => [
            'cnpj_basico' => $l->cnpj_basico,
            'cnpj' => Cnpj::daRaiz($l->cnpj_basico),
            'nome_socio' => $l->nome_socio,
            'tipo_socio' => $this->tipoSocio($l->ident_socio),
            'qualificacao' => $l->qualificacao,
            'qualificacao_descricao' => $this->qualificacoes()[$l->qualificacao] ?? null,
            'data_entrada' => $this->data($l->data_entrada),
            'faixa_etaria' => $this->faixaEtaria($l->faixa_etaria),
        ])->all();
    }

    /**
     * Participações que sumiram entre uma competência e outra.
     *
     * O `whereNotIn` sobre as ativas é o que trata o sócio que saiu e voltou: se ele está no
     * snapshot de hoje, a saída antiga é história, não patrimônio perdido.
     *
     * @param  list<string>  $ativas
     * @return list<array<string,mixed>>
     */
    private function linhasEncerradas(string $doc, ?string $nome, array $ativas): array
    {
        $query = DB::connection('rfb')->table('rfb_socio_evento')
            ->select('cnpj_basico', 'nome_socio', 'qualificacao', 'data_entrada')
            ->selectRaw('max(competencia) as competencia')
            ->where('tipo', 'S')
            ->where('doc_socio', $doc)
            ->groupBy('cnpj_basico', 'nome_socio', 'qualificacao', 'data_entrada');

        if ($nome !== null) {
            $query->where('nome_socio', $nome);
        }

        if ($ativas !== []) {
            $query->whereNotIn('cnpj_basico', $ativas);
        }

        return $query->orderByDesc('competencia')->limit(200)->get()->map(fn ($l) => [
            'cnpj_basico' => $l->cnpj_basico,
            'cnpj' => Cnpj::daRaiz($l->cnpj_basico),
            'nome_socio' => $l->nome_socio,
            'qualificacao' => $l->qualificacao,
            'qualificacao_descricao' => $this->qualificacoes()[$l->qualificacao] ?? null,
            'data_entrada' => $this->data($l->data_entrada),
            'saida_detectada_em' => $l->competencia,
        ])->all();
    }

    /** @return array<string,string> */
    private function qualificacoes(): array
    {
        static $mapa = null;

        if ($mapa === null) {
            $mapa = DB::connection('rfb')->table('rfb_qualificacao')->pluck('descricao', 'codigo')->all();
        }

        return $mapa;
    }

    private function tipoSocio(?string $ident): string
    {
        return match ($ident) {
            '1' => 'PJ',
            '2' => 'PF',
            '3' => 'estrangeiro',
            default => 'desconhecido',
        };
    }

    /** `AAAAMMDD` da RFB → `AAAA-MM-DD`. Zeros e datas impossíveis viram null, não 1970. */
    private function data(?string $bruto): ?string
    {
        if ($bruto === null || ! preg_match('/^(\d{4})(\d{2})(\d{2})$/', trim($bruto), $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    /**
     * Faixa etária do sócio, do layout da RFB. Serve para desempatar homônimo: um `JOSE DA SILVA`
     * de 71+ anos e outro de 21 a 30 não são a mesma pessoa, e é a única coisa no arquivo que
     * separa dois nomes iguais sob a mesma máscara.
     */
    private function faixaEtaria(?string $codigo): ?string
    {
        return match ($codigo) {
            '1' => '0 a 12 anos',
            '2' => '13 a 20 anos',
            '3' => '21 a 30 anos',
            '4' => '31 a 40 anos',
            '5' => '41 a 50 anos',
            '6' => '51 a 60 anos',
            '7' => '61 a 70 anos',
            '8' => '71 a 80 anos',
            '9' => 'mais de 80 anos',
            default => null,     // 0 = não se aplica (sócio PJ), vazio = não informado
        };
    }

    /** @return array{status:string, competencia:?string, confianca:string, ativas:list<array>, encerradas:list<array>} */
    private function vazio(string $status): array
    {
        return [
            'status' => $status,
            'competencia' => $this->competenciaSegura(),
            'confianca' => (string) config('rfb.confianca', 'INDICIO'),
            'ativas' => [],
            'encerradas' => [],
        ];
    }

    private function competenciaSegura(): ?string
    {
        try {
            return $this->competencia();
        } catch (\Throwable) {
            return null;
        }
    }
}
