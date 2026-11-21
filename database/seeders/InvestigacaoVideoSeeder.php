<?php

namespace Database\Seeders;

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Dados inteiramente fictícios para captura comercial; nunca consulta fornecedores. */
class InvestigacaoVideoSeeder extends Seeder
{
    /** Retorno sintético da varredura usado exclusivamente no filme de demonstração. */
    public static function pesquisaDemonstrativa(): array
    {
        return ['registros_encontrados' => 1,
            'matricula' => '12458', 'cartorio' => '2º RI de São Paulo/SP',
            'fonte' => 'ONR / RI DIGITAL', 'sintetico' => true];
    }

    public function run(): void
    {
        if (! app()->environment(['testing', 'local'])) {
            throw new \RuntimeException('Execute o seeder de vídeo somente em ambiente isolado local/testing.');
        }
        $this->seedNarrativa();
    }

    /** Universo fechado: os documentos são fixtures, nunca alvos de provedores. */
    public static function historia(): array
    {
        $cpf = static function (string $base): string {
            for ($n = 9; $n < 11; $n++) {
                $s = 0;
                for ($i = 0; $i < $n; $i++) {
                    $s += (int) $base[$i] * ($n + 1 - $i);
                }
                $d = 11 - $s % 11;
                $base .= $d >= 10 ? '0' : (string) $d;
            }

            return $base;
        };
        $people = [];
        foreach ([['felipe', 'Felipe Monteiro'], ['maria', 'Maria Monteiro'], ['rafael', 'Rafael Monteiro'], ['clara', 'Clara Nogueira'], ['andre', 'André Valença']] as $i => [$id, $nome]) {
            $people[] = ['id' => $id, 'type' => 'person', 'name' => $nome, 'document' => $cpf('90102030'.($i + 1)), 'label' => in_array($id, ['maria', 'rafael']) ? 'Possível parente' : 'Pessoa física'];
        }
        $companies = [
            ['id' => 'atlas', 'type' => 'company', 'name' => 'Atlas Tecnologia Demo', 'document' => '11222333000181', 'address' => 'address-b', 'owners' => ['felipe', 'clara']],
            ['id' => 'horizonte', 'type' => 'company', 'name' => 'Horizonte Serviços Demo', 'document' => '55666777000181', 'address' => 'address-c', 'owners' => ['felipe', 'andre']],
            ['id' => 'orion', 'type' => 'company', 'name' => 'Orion Participações Demo', 'document' => '12345678000195', 'address' => 'address-b', 'owners' => ['clara', 'maria']],
            ['id' => 'prisma', 'type' => 'company', 'name' => 'Prisma Gestão Demo', 'document' => '98765432000198', 'address' => 'address-c', 'owners' => ['rafael', 'andre']],
        ];
        $addresses = [];
        foreach ([['address-a', 'Rua Exemplo A', '1520'], ['address-b', 'Avenida Exemplo B', '240'], ['address-c', 'Alameda Exemplo C', '85']] as [$id,$street,$number]) {
            $addresses[] = ['id' => $id, 'type' => 'address', 'name' => $street.', '.$number, 'street' => $street, 'number' => $number, 'city' => 'São Paulo', 'state' => 'SP', 'label' => 'Endereço demonstrativo'];
        }
        $phones = [['id' => 'phone-a', 'type' => 'phone', 'name' => '(11) 00000-0101', 'label' => 'Contato investigativo'], ['id' => 'phone-b', 'type' => 'phone', 'name' => '(11) 00000-0202', 'label' => 'Titular da linha · indício']];
        $vehicles = [];
        foreach ([['car-a', 'Hatch · demonstração', 'DME1A01', 'felipe'], ['car-b', 'Utilitário · demonstração', 'DME2B02', 'orion'], ['car-c', 'Sedã · demonstração', 'DME3C03', 'prisma']] as [$id,$name,$plate,$owner]) {
            $vehicles[] = ['id' => $id, 'type' => 'vehicle', 'name' => $name, 'plate' => $plate, 'owner' => $owner, 'year' => '2024', 'label' => 'Veículo'];
        }
        $properties = [];
        foreach ([['home-a', 'Residência demonstrativa', '12458', 'felipe'], ['home-b', 'Sala comercial demonstrativa', '12459', 'atlas'], ['home-c', 'Galpão demonstrativo', '12460', 'orion']] as [$id,$name,$registration,$owner]) {
            $properties[] = ['id' => $id, 'type' => 'property', 'name' => $name, 'registration' => $registration, 'owner' => $owner, 'registry' => '2º Registro de Imóveis · SP', 'label' => 'Imóvel matriculado'];
        }
        $edges = [];
        foreach ($companies as $c) {
            foreach ($c['owners'] as $owner) {
                $edges[] = ['from' => $owner, 'to' => $c['id'], 'label' => 'Sócio', 'kind' => 'societario'];
            }
            $edges[] = ['from' => $c['id'], 'to' => $c['address'], 'label' => 'Endereço cadastral', 'kind' => 'endereco'];
        }
        foreach ([['felipe', 'maria', 'Possível parente'], ['felipe', 'rafael', 'Possível parente'], ['felipe', 'address-a', 'Endereço investigativo'], ['felipe', 'phone-a', 'Telefone investigativo'], ['felipe', 'phone-b', 'Consulta de telefone'], ['phone-b', 'clara', 'Titular da linha']] as [$a,$b,$label]) {
            $edges[] = ['from' => $a, 'to' => $b, 'label' => $label, 'kind' => str_contains($label, 'parente') ? 'indicio' : 'contato'];
        }
        foreach (array_merge($vehicles, $properties) as $b) {
            $edges[] = ['from' => $b['owner'], 'to' => $b['id'], 'label' => 'Proprietário', 'kind' => 'bem'];
        }

        return ['synthetic' => true, 'root' => 'felipe', 'entities' => array_merge($people, $companies, $addresses, $phones, $vehicles, $properties), 'edges' => $edges];
    }

    private function seedNarrativa(): void
    {
        DB::transaction(function () {
            $s = self::historia();
            $u = User::firstOrCreate(['email' => 'demo.video.v3@oficialdata.com.br'], ['name' => 'Demo', 'sobrenome' => 'Filme', 'telefone' => '(11) 00000-0000', 'password' => bcrypt('12312312'), 'is_admin' => true, 'email_verified_at' => now(), 'terms_version' => config('legal.terms_version', '1.0'), 'privacy_version' => config('legal.privacy_version', '1.0')]);
            Investigacao::where('user_id', $u->id)->delete();
            BemEncontrado::where('user_id', $u->id)->delete();
            ConsultaResultado::whereIn('consulta_lote_id', ConsultaLote::where('user_id', $u->id)->select('id'))->delete();
            ConsultaLote::where('user_id', $u->id)->delete();
            Participante::where('user_id', $u->id)->delete();
            Cliente::where('user_id', $u->id)->delete();
            $entities = collect($s['entities'])->keyBy('id');
            $people = [];
            $companies = [];
            foreach ($entities->where('type', 'person') as $p) {
                $people[$p['id']] = Cliente::create(['user_id' => $u->id, 'nome' => $p['name'], 'documento' => $p['document'], 'tipo_pessoa' => 'PF', 'origem_tipo' => 'INVESTIGACAO']);
            }
            $root = $people['felipe'];
            $inv = Investigacao::create(['user_id' => $u->id, 'nome' => 'Uma informação. Toda a investigação.', 'alvo_tipo' => 'documento', 'alvo_documento' => $root->documento, 'alvo_nome' => $root->nome, 'alvo_cliente_id' => $root->id, 'finalidade_lgpd' => 'Universo fictício exclusivo para demonstração', 'grafo' => []]);
            $lote = ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 9, 'fontes_selecionadas' => ['cadastro', 'participacao_societaria', 'investigativa_cpf']]);
            foreach ($entities->where('type', 'company') as $c) {
                $pj = $companies[$c['id']] = Participante::create(['user_id' => $u->id, 'cliente_id' => $root->id, 'razao_social' => $c['name'], 'documento' => $c['document'], 'tipo_documento' => 'PJ', 'origem_tipo' => 'INVESTIGACAO']);
                $a = $entities[$c['address']];
                $qsa = [];
                foreach ($c['owners'] as $owner) {
                    $p = $people[$owner];
                    $qsa[] = ['nome' => $p->nome, 'cpf_cnpj' => '***'.substr($p->documento, 3, 6).'**', 'qualificacao' => 'Sócio', 'tipo' => 'PF'];
                    BemEncontrado::create(['user_id' => $u->id, 'cliente_id' => $p->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $p->documento, 'tipo' => 'empresa', 'identificador' => $c['document'], 'vinculo' => 'socio', 'confianca' => 'INDICIO', 'descricao' => $c['name'], 'fonte' => 'participacao_societaria', 'consultado_em' => now(), 'detalhes' => ['cnpj' => $c['document'], 'razao_social' => $c['name'], 'qualificacao' => 'Sócio']]);
                }
                ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $pj->id, 'alvo_tipo' => 'participante', 'alvo_documento' => $pj->documento, 'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => ['razao_social' => $c['name'], 'cnpj' => $c['document'], 'qsa' => $qsa, 'endereco' => ['logradouro' => $a['street'], 'numero' => $a['number'], 'bairro' => 'DEMONSTRAÇÃO', 'municipio' => 'SÃO PAULO', 'uf' => 'SP', 'cep' => '00000000']]]);
            }
            ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $root->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $root->documento, 'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => ['investigativa_cpf' => ['status' => 'Positiva', 'nome' => $root->nome, 'telefones' => [['numero' => '11000000101'], ['numero' => '11000000202']], 'enderecos' => ['RUA EXEMPLO A, 1520, DEMONSTRAÇÃO, SÃO PAULO - SP, 00000000'], 'parentes' => [['nome' => $people['maria']->nome, 'cpf' => $people['maria']->documento, 'parentesco' => 'Possível parente'], ['nome' => $people['rafael']->nome, 'cpf' => $people['rafael']->documento, 'parentesco' => 'Possível parente']]]]]);
            $reverse = ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['titular_telefone']]);
            ConsultaResultado::create(['consulta_lote_id' => $reverse->id, 'cliente_id' => $root->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $root->documento, 'status' => 'sucesso', 'consultado_em' => now(), 'resultado_dados' => ['titular_telefone' => ['telefone' => '11000000202', 'titular_documento' => $people['clara']->documento, 'titular_nome' => $people['clara']->nome]]]);
            foreach ($entities->whereIn('type', ['vehicle', 'property']) as $b) {
                $owner = $people[$b['owner']] ?? $companies[$b['owner']];
                $pf = isset($people[$b['owner']]);
                $im = $b['type'] === 'property';
                BemEncontrado::create(['user_id' => $u->id, ($pf ? 'cliente_id' : 'participante_id') => $owner->id, 'alvo_tipo' => $pf ? 'cliente' : 'participante', 'alvo_documento' => $owner->documento, 'tipo' => $im ? 'imovel_matriculado' : 'veiculo', 'identificador' => $im ? $b['registration'] : $b['plate'], 'vinculo' => 'proprietario', 'confianca' => 'REGISTRO_OFICIAL', 'descricao' => $b['name'], 'fonte' => $im ? 'registradores_matricula' : 'senatran', 'consultado_em' => now(), 'detalhes' => $im ? ['matricula' => $b['registration'], 'cartorio' => $b['registry'], 'cns' => '11.002-0', 'uf' => 'SP'] : ['placa' => $b['plate'], 'ano' => $b['year'], 'proprietario_documento' => $owner->documento, 'proprietario_nome' => $entities[$b['owner']]['name']]]);
            }
            $this->command?->info('Universo fictício V3 criado: '.$inv->id);
        });
    }
}
