// public/js/campos-consulta.js
// Registro ÚNICO dos parâmetros que uma fonte pode exigir do usuário: rótulo, tipo de input,
// máscara de digitação e janela civil das datas.
//
// 🔴 Existe porque o mesmo formulário passou a ter DOIS consumidores: a etapa 2 de
// `/app/consultas` (`consulta-fontes.js`) e a fase 2 do drawer do canvas de investigação
// (`investigacao.js`). Duas cópias divergiriam no pior lugar possível — um rótulo ou uma máscara
// diferente entre as telas manda parâmetro fora de formato para a origem, e parâmetro inválido na
// InfoSimples volta 606/607 FATURADO. Uma fonte que peça campo novo = 1 linha aqui + 1 no
// validador de `ConsultaController::executarFontes`.
//
// Só DADO e função pura. Nada aqui desenha, busca ou conhece a estrutura de nenhuma das telas.
(function () {
    'use strict';

    // Requisitos de ALVO (config advocacia.requisitos_alvo) → como desenhar o input.
    // Acrescentar fonte que peça campo novo = 1 linha aqui + 1 no validador do controller.
    // UFs válidas — espelho de App\Support\Uf::TODAS. `size:2` no backend aceitava "XX", e numa
    // fonte paga isso vira 606/607 FATURADO por erro de digitação.
    var UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG',
               'PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];

    // Máscaras de entrada. Cada uma devolve o valor JÁ no formato que o backend espera — a tela
    // não pode ser a única guarda (o POST é chamável direto), mas errar aqui custa uma chamada
    // paga, então vale impedir a digitação errada antes de ela virar requisição.
    var MASCARAS = {
        digitos: function (v) { return String(v).replace(/\D/g, ''); },
        uf: function (v) { return String(v).replace(/[^a-zA-Z]/g, '').toUpperCase().slice(0, 2); },
        // SQL da Prefeitura de SP: 11 dígitos exibidos como 000.000.0000-0.
        sql: function (v) {
            var d = String(v).replace(/\D/g, '').slice(0, 11);
            if (d.length > 10) return d.slice(0,3) + '.' + d.slice(3,6) + '.' + d.slice(6,10) + '-' + d.slice(10);
            if (d.length > 6) return d.slice(0,3) + '.' + d.slice(3,6) + '.' + d.slice(6);
            if (d.length > 3) return d.slice(0,3) + '.' + d.slice(3);
            return d;
        },
        // CNO da obra: 12 dígitos exibidos como 00.000.00000/00, a grafia da própria tela da
        // Receita. O `padStart` que ela faz ao sair do campo é do backend (`App\Support\Cno`) —
        // aqui só se formata o que já foi digitado, para não completar número por conta própria.
        cno: function (v) {
            var d = String(v).replace(/\D/g, '').slice(0, 12);
            if (d.length > 10) return d.slice(0,2) + '.' + d.slice(2,5) + '.' + d.slice(5,10) + '/' + d.slice(10);
            if (d.length > 5) return d.slice(0,2) + '.' + d.slice(2,5) + '.' + d.slice(5);
            if (d.length > 2) return d.slice(0,2) + '.' + d.slice(2);
            return d;
        },
        // CAR e códigos de imóvel: alfanumérico com hífen/ponto, sempre em caixa alta.
        codigo: function (v) { return String(v).replace(/[^a-zA-Z0-9.\-\/]/g, '').toUpperCase(); },
        // Nome de município: letras, espaço, hífen e apóstrofo. Dígito aqui é erro de digitação.
        municipio: function (v) { return String(v).replace(/[^a-zA-ZÀ-ÿ\s'\-]/g, '').replace(/\s{2,}/g, ' '); },
        // Logradouro do imóvel (AVCB): letras, dígitos ("Rua 25 de Março"), ponto, hífen, barra e º.
        logradouro: function (v) { return String(v).replace(/[^a-zA-ZÀ-ÿ0-9\s.'\-\/ºª°]/g, '').replace(/\s{2,}/g, ' '); },
        // Nome de pessoa: igual ao município mais o ponto (`Jr.`). Dígito num nome é sempre erro —
        // em geral um documento colado no campo errado.
        nome: function (v) { return String(v).replace(/[^a-zA-ZÀ-ÿ\s'\-\.]/g, '').replace(/\s{2,}/g, ' '); },
        // 🔴 **Placa, corrigida POR POSIÇÃO.** As duas formas brasileiras têm as mesmas casas
        // fixas: 1ª a 3ª são SEMPRE letra, a 4ª SEMPRE dígito, a 6ª e a 7ª SEMPRE dígito. Só a 5ª
        // aceita as duas coisas (dígito no padrão antigo `ABC1234`, letra no Mercosul `ABC1D23`).
        //
        // Isso torna a troca `0`↔`O` e `1`↔`I` corrigível sem chute: numa casa de letra o dígito
        // `0` não pode existir, então ele SÓ pode ser um `O` mal lido — e vice-versa. É o erro
        // real que chegou em 2026-08-27: `AT01C35` (com zero na 3ª casa) era recusado como "não é
        // placa", e o usuário não tinha como saber qual caractere estava errado. Agora vira
        // `ATO1C35` enquanto ele digita.
        //
        // ⚠️ A correção para de propósito nos pares AMBÍGUOS. `P` e `0` (o outro engano do mesmo
        // dia) não são corrigíveis: `P` é letra válida na 1ª–3ª e na 5ª casa, `0` é dígito válido
        // na 4ª, 6ª e 7ª — trocar um pelo outro seria a tela inventando placa. Para esses, quem
        // orienta é `valida()`, dizendo QUAL casa está errada.
        placa: function (v) {
            var bruto = String(v).replace(/[^a-zA-Z0-9]/g, '').toUpperCase().slice(0, 7);
            var PARA_LETRA = { '0': 'O', '1': 'I' };
            var PARA_DIGITO = { 'O': '0', 'Q': '0', 'I': '1' };
            var saida = '';

            for (var i = 0; i < bruto.length; i++) {
                var c = bruto.charAt(i);
                if (i < 3) { c = PARA_LETRA[c] || c; }
                else if (i === 3 || i > 4) { c = PARA_DIGITO[c] || c; }
                saida += c;
            }

            return saida;
        },
        email: function (v) { return String(v).replace(/\s/g, ''); },
        texto: function (v) { return String(v); }
    };

    // ── Validação por campo: a frase que aparece EMBAIXO do input, ainda durante a digitação.
    //
    // 🔴 Existe porque a máscara sozinha não ensina. Ela impede o caractere impossível, mas o campo
    // meio preenchido, ou preenchido com a forma errada, ficava silencioso até o POST — e aí o erro
    // voltava como 422 genérico depois do clique em Executar, longe do input que o causou. Pior nas
    // fontes pagas: argumento fora de formato não devolve erro na origem, devolve "não encontrado"
    // DEPOIS de cobrar.
    //
    // Cada função recebe o valor JÁ mascarado e devolve a frase do problema, ou `''` quando está
    // bom. Campo vazio nunca acusa: quem cobra preenchimento é o `*` do rótulo e o botão travado —
    // acusar enquanto o usuário ainda nem digitou é ruído.
    var VALIDACOES = {
        uf: function (v) {
            return v.length === 2 && UFS.indexOf(v) === -1 ? 'UF inexistente.' : '';
        },
        // 🔴 Diz QUAL casa está errada, não "formato inválido". Foi o caso de 2026-08-27: o usuário
        // olhou `AT01C35` por minutos sem ver que o 3º caractere era um zero no lugar de uma letra.
        placa: function (v) {
            if (v.length < 7) {
                return 'Faltam ' + (7 - v.length) + ' caractere' + (7 - v.length > 1 ? 's' : '')
                    + ': a placa tem 7 (ABC1234 ou ABC1D23).';
            }

            for (var i = 0; i < 3; i++) {
                if (!/[A-Z]/.test(v.charAt(i))) {
                    return (i + 1) + 'ª posição deve ser LETRA: você digitou "' + v.charAt(i) + '".';
                }
            }

            var casasDigito = [3, 5, 6];
            for (var j = 0; j < casasDigito.length; j++) {
                var pos = casasDigito[j];
                if (!/[0-9]/.test(v.charAt(pos))) {
                    return (pos + 1) + 'ª posição deve ser NÚMERO: você digitou "' + v.charAt(pos) + '".';
                }
            }

            return /^[A-Z]{3}[0-9][0-9A-Z][0-9]{2}$/.test(v) ? '' : 'Placa fora do padrão.';
        },
        telefone: function (v) {
            if (v.length === 0) { return ''; }
            var n = v.replace(/^55/, '');

            return (n.length === 10 || n.length === 11)
                ? '' : 'Informe DDD + número (10 ou 11 dígitos). Faltam ou sobram dígitos.';
        },
        email: function (v) {
            return v === '' || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? '' : 'E-mail incompleto.';
        },
        nome_busca: function (v) {
            return v.trim() === '' || v.trim().split(/\s+/).length >= 2
                ? '' : 'Informe o nome COMPLETO: uma palavra só devolve resultado demais.';
        },
        // SQL da Prefeitura de SP: 11 dígitos, exibidos com os separadores.
        sql: function (v) {
            var d = v.replace(/\D/g, '');

            return d.length === 0 || d.length === 11 ? '' : 'O SQL tem 11 dígitos (faltam ' + (11 - d.length) + ').';
        },
        // 🔴 CNO com DV, o MESMO algoritmo da origem (`App\Support\Cno::valido`, portado do bundle
        // da Receita). Não é o mod-11 de CPF/CNPJ: pesos [7,4,1,8,5,2,1,6,3,7,4] e o fechamento
        // mistura a dezena com a unidade da soma. Vale a pena aqui porque o erro é caro do jeito
        // mais chato: sem esta checagem, um dígito trocado só é descoberto DEPOIS de dezenas de
        // minutos de robô contra o captcha da Receita, para a origem responder "não cadastrado".
        cno: function (v) {
            var d = v.replace(/\D/g, '');

            if (d.length === 0) return '';
            if (d.length > 12) return 'O CNO tem 12 dígitos.';

            var cno = d.padStart(12, '0');

            // 🔴 Ponto cego do algoritmo da origem: com tudo zerado a soma é zero e o DV fecha —
            // `000000000000` PASSA na conta e só é recusado depois de uma corrida de robô inteira.
            // Gêmeo do guard em `App\Support\Cno::valido`; mudou aqui, mude lá.
            if (/^0+$/.test(cno)) return 'O CNO informado é só zeros. Confira o número.';
            var pesos = [7,4,1,8,5,2,1,6,3,7,4];
            var soma = 0;
            for (var i = 0; i < 11; i++) soma += parseInt(cno[i], 10) * pesos[i];
            var dv = (10 - (Math.floor(soma / 10) % 10 + soma % 10) % 10) % 10;

            return dv === parseInt(cno[11], 10) ? '' : 'O dígito verificador do CNO não confere. Confira o número.';
        },
        // Cartório vai por NÚMERO ordinal: "1º RI" ou "01" devolvem 607 FATURADO na origem.
        imovel_cartorio: function (v) {
            return v === '' || /^[1-9]\d{0,2}$/.test(v) ? '' : 'Use só o número do RI (1 para 1º RI), sem zero à esquerda.';
        },
        titulo_eleitoral: function (v) {
            var d = v.replace(/\D/g, '');

            return d.length === 0 || d.length === 12 ? '' : 'O título eleitoral tem 12 dígitos.';
        }
    };

    var CAMPOS_ALVO = [
        // ONDE a consulta é feita. Diferente de todo o resto deste array, os dois primeiros
        // NÃO são requisito de fonte nenhuma: aparecem quando alguma fonte marcada honra o
        // escopo territorial (`data-escopo-territorial`) e, em branco, valem o cadastro do
        // alvo — exatamente como antes de existirem.
        //
        // 🔴 Existem porque a UF vinha só do cadastro e ninguém podia mudá-la: uma empresa de
        // SP não conseguia pedir a CND Estadual do RJ, onde ela opera, e as certidões de TJ
        // estadual (que gateiam por UF) eram inalcançáveis para qualquer alvo de fora — mesmo
        // quando é lá que corre o processo. Ver `App\Support\EscopoConsulta`.
        //
        // ORDEM: UF antes do município, pela mesma razão do par do cartório logo abaixo — é a
        // UF que dá sentido ao município, e invertê-los faz o usuário digitar a cidade de um
        // estado que ainda não escolheu.
        { chave: 'uf', label: 'UF da consulta', maxLength: 2, mascara: 'uf', valida: 'uf', controle: 'uf', escopo: true },
        { chave: 'municipio', label: 'Município da consulta', maxLength: 80, mascara: 'municipio', escopo: true },
        // A COMARCA do TJMG, que não é o município do alvo: uma comarca cobre vários municípios, e
        // a certidão vale só para a que foi pedida. `controle: 'lista'` desenha um `<select>` com
        // as 298 opções reais (`App\Support\ComarcaTjmg`), servidas pela tela em
        // `#fontes-opcoes-escopo` — as mesmas do `<select>` do RUPE.
        //
        // 🔴 Lista, e não texto livre: digitar "Bh" ou o nome de um município que NÃO é sede de
        // comarca deixa a fonte indisponível depois de o usuário já ter montado a consulta. Aqui
        // ele só consegue escolher o que a origem aceita.
        { chave: 'comarca', label: 'Comarca do TJMG', controle: 'lista', escopo: true, largura: 'sm:col-span-2' },
        { chave: 'ano', label: 'Ano consultado', tipo: 'number', min: '1900', max: function () { return String(new Date().getFullYear()); }, mascara: 'digitos' },
        { chave: 'sql', label: 'SQL do imóvel (11 dígitos)', inputMode: 'numeric', maxLength: 20, placeholder: '000.000.0000-0', mascara: 'sql', valida: 'sql' },
        // Certidão de IPTU do imóvel: a cidade é uma LISTA com só as abertas (opções servidas pela
        // tela em `#fontes-opcoes-escopo`, valor = chave do mapa); a inscrição vai como no carnê,
        // porque cada prefeitura tem o seu formato e a fonte normaliza por sistema.
        { chave: 'imovel_prefeitura', label: 'Cidade do imóvel', controle: 'lista' },
        { chave: 'inscricao_imobiliaria', label: 'Inscrição imobiliária (carnê do IPTU)', maxLength: 40, placeholder: 'Como no carnê do IPTU' },
        // AVCB do imóvel: endereço DIGITADO (nunca o da Receita, que é a sede), só municípios de SP.
        { chave: 'imovel_logradouro', label: 'Logradouro do imóvel', maxLength: 120, placeholder: 'Rua Alfredo Pujol', mascara: 'logradouro', largura: 'sm:col-span-2' },
        { chave: 'imovel_numero', label: 'Número do imóvel', inputMode: 'numeric', maxLength: 6, placeholder: '930', mascara: 'digitos' },
        { chave: 'imovel_cidade', label: 'Município do imóvel (SP)', maxLength: 80, placeholder: 'São Paulo', mascara: 'municipio' },
        // Certidão de Obra (CNO). O par vem SEMPRE do cliente — não derivamos nenhum dos dois do
        // SQL, da matrícula ou do CNPJ do incorporador.
        { chave: 'cno', label: 'CNO da obra', inputMode: 'numeric', maxLength: 16, placeholder: '00.000.00000/00', mascara: 'cno', valida: 'cno' },
        // 🔴 Opcional de propósito, e o placeholder diz o padrão: a aferição é obrigatória na
        // ORIGEM, mas o valor de quem não tem uma é `000` — que o backend completa. Exigi-la aqui
        // deixaria a fonte indisponível para quem só tem o CNO, que é o caso comum de quem compra.
        { chave: 'afericao', label: 'Aferição da obra (opcional)', inputMode: 'numeric', maxLength: 3, placeholder: '000', mascara: 'digitos', largura: 'sm:col-span-1' },
        { chave: 'cib', label: 'CIB do imóvel rural', maxLength: 30, mascara: 'codigo' },
        { chave: 'nirf', label: 'NIRF do imóvel rural', maxLength: 30, mascara: 'codigo' },
        { chave: 'car', label: 'Nº do CAR', maxLength: 60, placeholder: 'UF-0000000-XXXX...', mascara: 'codigo' },
        { chave: 'codigo_imovel', label: 'Código do imóvel no SNCR', maxLength: 30, mascara: 'codigo' },
        { chave: 'uf_sede', label: 'UF da sede do imóvel', maxLength: 2, mascara: 'uf', valida: 'uf', controle: 'uf', largura: 'sm:col-span-1' },
        { chave: 'municipio_sede', label: 'Município da sede do imóvel', maxLength: 80, mascara: 'municipio' },
        // Visualização de matrícula (RI Digital/ONR). O cartório vai por NÚMERO ordinal: mandar
        // "1º RI - SÃO PAULO" devolve 607 FATURADO. E município/UF são os do CARTÓRIO, não os do
        // imóvel — a matrícula de um imóvel pode estar registrada na comarca vizinha.
        //
        // 🔴 ORDEM = cascata. A UF vem ANTES do município porque a lista de municípios depende
        // dela: com o município desenhado primeiro, o usuário o preenchia com a UF ainda vazia,
        // a lista nunca tinha sido carregada e ele digitava o nome à mão — foi assim que saiu
        // "Taquatiringa" no teste do lote 302.
        { chave: 'imovel_matricula', label: 'Nº da matrícula (ou CNM)', maxLength: 40, placeholder: '21916', mascara: 'codigo' },
        { chave: 'imovel_uf', label: 'UF do cartório', maxLength: 2, placeholder: 'SP', mascara: 'uf', valida: 'uf', controle: 'uf' },
        { chave: 'imovel_municipio', label: 'Município do cartório', maxLength: 80, placeholder: 'Escolha a UF primeiro', mascara: 'municipio', controle: 'municipio', largura: 'sm:col-span-2' },
        { chave: 'imovel_cartorio', label: 'Cartório (nº do RI)', inputMode: 'numeric', maxLength: 3, placeholder: '1 = 1º RI', mascara: 'digitos', valida: 'imovel_cartorio' },
        // Detalhe da parcela SIGEF. Chega SEMPRE por prefill do dossiê de bens — o usuário
        // não tem como saber um UUID de cabeça, e digitá-lo errado é chamada paga perdida.
        // 60, não 36: o POST aceita `max:60` e `REGEX_PARCELA_CODIGO` corta por CHARSET, não por
        // comprimento — nem todo identificador do SIGEF é UUID. Cortar em 36 aqui truncaria em
        // SILÊNCIO um código que o backend aceitaria, e código truncado não dá erro: dá 606 pago.
        { chave: 'parcela_codigo', label: 'Código da parcela (SIGEF)', maxLength: 60, placeholder: 'vem da Busca de Bens', mascara: 'codigo' },
        // JUCESP. O NIRE é o número de registro da empresa na Junta e endereça a família inteira:
        // a origem RECUSA o CNPJ na relação de atos e cobra `606` de R$ 0,28 para dizer isso. Vem
        // por prefill da Certidão Simplificada (ou da Ficha completa), que o devolvem — digitá-lo
        // de cabeça é possível, mas raro.
        { chave: 'nire', label: 'NIRE da empresa (JUCESP)', inputMode: 'numeric', maxLength: 20, placeholder: 'vem da Certidão Simplificada', mascara: 'digitos' },
        // O ato a baixar. Chega SEMPRE por prefill da relação de documentos, como o UUID do SIGEF:
        // ninguém sabe um número de registro de cabeça. `registro` e não `protocolo` — os dois vêm
        // no mesmo item da relação, e mandar o protocolo devolve `606` FATURADO.
        { chave: 'registro', label: 'Registro do ato (JUCESP)', maxLength: 30, placeholder: 'vem de Documentos arquivados', mascara: 'codigo' },
        // Confirmação de proprietário. Chega por prefill do bem descoberto (o identificador do bem
        // É a placa), mas é campo DIGITÁVEL na venda avulsa de propósito: a placa que se quer
        // conferir costuma vir de fora do sistema — foto de boletim, contrato, o carro na porta do
        // escritório — e quem tem a placa é justamente quem NÃO sabe de quem é o carro.
        { chave: 'placa', label: 'Placa do veículo', maxLength: 7, placeholder: 'ABC1D23', mascara: 'placa', valida: 'placa' },
        // Busca inversa: o termo pesquisado, não o nome do titular do CPF do alvo (esse é `nome`,
        // em CAMPOS_PF). O rótulo diz "pesquisado" justamente porque os dois podem aparecer no
        // mesmo card — um CPF marcado com o MPT e esta fonte juntos desenham os dois inputs.
        //
        // 🔴 Sem máscara de propósito: nome tem acento, apóstrofo, "de", "dos". Qualquer filtro de
        // caractere aqui mutilaria o argumento e a origem devolveria "não encontrado" DEPOIS de
        // consumir a consulta do plano. Quem recusa nome de uma palavra só é `ComandoSkynet::Nome`.
        { chave: 'nome_busca', label: 'Nome completo pesquisado', maxLength: 120, placeholder: 'Nome e sobrenome', mascara: 'nome', valida: 'nome_busca', largura: 'sm:col-span-2' },
        // As outras duas buscas inversas. Máscara `digitos` no telefone porque o bot quer DDD +
        // número TUDO JUNTO: mandar `(11) 99999-9999` gasta a consulta para receber "não
        // encontrado". O `+55` colado também sai — quem o remove é `ComandoSkynet::Telefone`.
        { chave: 'telefone', label: 'Telefone pesquisado', inputMode: 'tel', maxLength: 13, placeholder: '11999999999', mascara: 'digitos', valida: 'telefone' },
        // 🔴 Sem máscara: e-mail tem ponto, hífen, `+` e underline, e qualquer filtro de caractere
        // mutilaria o argumento. `tipo: 'email'` dá o teclado certo no celular; quem recusa
        // endereço inválido é `ComandoSkynet::Email`, de graça, antes de sair.
        { chave: 'email', label: 'E-mail pesquisado', tipo: 'email', maxLength: 120, placeholder: 'nome@dominio.com', mascara: 'email', valida: 'email', largura: 'sm:col-span-2' }
    ];

    // Índice das chaves de CAMPOS_ALVO. `requisitosDoAlvo` devolve UMA lista (campos do alvo +
    // campos da pessoa física juntos); quem desenha precisa separar as duas famílias, e a
    // separação é exatamente "está em CAMPOS_ALVO?".
    var CHAVES_CAMPO_ALVO = CAMPOS_ALVO.map(function (campo) { return campo.chave; });

    // Janela civil das datas digitadas (nascimento, expedição de documento). Gêmeo de
    // `App\Support\DataInformada` no PHP — mudou de um lado, mude do outro.
    //
    // 🔴 Existe porque `<input type="date">` vale uma data COMPLETA no primeiro dígito do ano:
    // digitar 2002 passa por `0002-…`, e o `change` do browser dispara ali. Esse valor parcial
    // era guardado no perfil durável do CPF, ia para a origem e voltava `608` FATURADO.
    var DATA_MINIMA = '1900-01-01';
    function dataHojeIso() {
        var d = new Date();
        return d.getFullYear() + '-'
            + String(d.getMonth() + 1).padStart(2, '0') + '-'
            + String(d.getDate()).padStart(2, '0');
    }
    function dataCivilValida(valor) {
        var v = String(valor || '').trim();
        if (v === '') return false;
        if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return false;

        var data = new Date(v + 'T12:00:00Z');
        return !isNaN(data.getTime()) && data.toISOString().slice(0, 10) === v
            && v >= DATA_MINIMA && v <= dataHojeIso();
    }

    // Campos de IDENTIDADE da pessoa física (`advocacia.requisitos_pf`). Fica aqui, e não
    // dentro do render do chip, porque a ficha de parâmetros precisa do rótulo de cada campo
    // sem redesenhar o formulário.
    var CAMPOS_PF = [
        { chave: 'nome', label: 'Nome completo', tipo: 'text', mascara: 'nome', largura: 'sm:col-span-2' },
        { chave: 'birthdate', label: 'Nascimento', tipo: 'date' },
        { chave: 'uf_nascimento', label: 'UF nascimento', tipo: 'text', max: 2, mascara: 'uf', valida: 'uf' },
        // `uf` MUDOU de lugar: virou campo de ALVO (`CAMPOS_ALVO`, rótulo "UF da
        // consulta") porque deixou de ser só o domicílio do CPF — é a UF ESCOLHIDA
        // para a consulta, e PJ também precisa dela. Desenhá-la aqui também faria
        // o mesmo campo aparecer duas vezes no card de um CPF com o MPT marcado.
        // O requisito do MPT continua valendo: `requisitos_pf` pede `uf`, e como
        // `uf` agora está em `CHAVES_CAMPO_ALVO`, o campo sai na grade de alvo com
        // asterisco e prende o card aberto até ser preenchido, como antes.
        { chave: 'nome_mae', label: 'Nome da mãe', tipo: 'text', mascara: 'nome', largura: 'sm:col-span-2' },
        { chave: 'nome_pai', label: 'Nome do pai', tipo: 'text', mascara: 'nome', largura: 'sm:col-span-2' },
        { chave: 'titulo_eleitoral', label: 'Título eleitoral', tipo: 'text', max: 12, inputMode: 'numeric', placeholder: '12 dígitos', mascara: 'digitos', valida: 'titulo_eleitoral' },
        // Atestado de antecedentes da SSP-SP: o único caso em que a fonte não parte
        // do CPF — é emitida contra o documento de identidade. `genero` tem só dois
        // valores na origem, então é select (chutar gênero cobraria 611 billable).
        // Estes 4 NÃO vão para o perfil durável: são o mínimo necessário por
        // consulta e RG de terceiro guardado é exposição sem ganho (minimização).
        { chave: 'genero', label: 'Gênero (documento)', opcoes: [
            { valor: '', label: '-' },
            { valor: 'MASCULINO', label: 'Masculino' },
            { valor: 'FEMININO', label: 'Feminino' }
        ] },
        // Exigidos pelo TJAL (os 3 modelos). Ambos são SELECT de propósito: o portal guarda
        // CÓDIGO, não texto, e a fonte traduz pelo rótulo — texto livre ("brasileiro(a)",
        // "Brasil") não casaria na tabela e o alvo seria recusado sem o usuário entender.
        // Nacionalidade: as 191 que o servidor do TJAL devolveu com código (NacionalidadesTjal.php),
        // na grafia do portal, Brasileira primeiro. Americano, Equatoriano, Russo e Turco faltam —
        // o portal não os separa por busca — e ficam fora da lista de propósito: oferecer uma
        // opção sem código seria prometer uma certidão que o motor vai recusar.
        { chave: 'nacionalidade', label: 'Nacionalidade', opcoes: [
            { valor: '', label: '-' },
            { valor: 'Brasileira', label: 'Brasileira' },
            { valor: 'Afegane', label: 'Afegane' },
            { valor: 'Albanês', label: 'Albanês' },
            { valor: 'Alemão', label: 'Alemão' },
            { valor: 'Andorrano', label: 'Andorrano' },
            { valor: 'Angolano', label: 'Angolano' },
            { valor: 'Antiguano', label: 'Antiguano' },
            { valor: 'Árabe', label: 'Árabe' },
            { valor: 'Argelino', label: 'Argelino' },
            { valor: 'Argentino', label: 'Argentino' },
            { valor: 'Armênio', label: 'Armênio' },
            { valor: 'Australiano', label: 'Australiano' },
            { valor: 'Austríaco', label: 'Austríaco' },
            { valor: 'Azerbaidjano', label: 'Azerbaidjano' },
            { valor: 'Bahamense', label: 'Bahamense' },
            { valor: 'Barbadiano', label: 'Barbadiano' },
            { valor: 'Bareinito', label: 'Bareinito' },
            { valor: 'Belga', label: 'Belga' },
            { valor: 'Belizenho', label: 'Belizenho' },
            { valor: 'Bengalês', label: 'Bengalês' },
            { valor: 'Beninense', label: 'Beninense' },
            { valor: 'Betchuano', label: 'Betchuano' },
            { valor: 'Bielorrusso', label: 'Bielorrusso' },
            { valor: 'Birmanês', label: 'Birmanês' },
            { valor: 'Boliviano', label: 'Boliviano' },
            { valor: 'Bósnio', label: 'Bósnio' },
            { valor: 'Britânico', label: 'Britânico' },
            { valor: 'Bruneano', label: 'Bruneano' },
            { valor: 'Búlgaro', label: 'Búlgaro' },
            { valor: 'Burquinense', label: 'Burquinense' },
            { valor: 'Burundinês', label: 'Burundinês' },
            { valor: 'Butanês', label: 'Butanês' },
            { valor: 'Cabo-Verdiano', label: 'Cabo-Verdiano' },
            { valor: 'Camaronês', label: 'Camaronês' },
            { valor: 'Cambojano', label: 'Cambojano' },
            { valor: 'Canadense', label: 'Canadense' },
            { valor: 'Cascais', label: 'Cascais' },
            { valor: 'Catariano', label: 'Catariano' },
            { valor: 'Cazaque', label: 'Cazaque' },
            { valor: 'Centro-Africano', label: 'Centro-Africano' },
            { valor: 'Chadiano', label: 'Chadiano' },
            { valor: 'Chileno', label: 'Chileno' },
            { valor: 'Chinês', label: 'Chinês' },
            { valor: 'Cingalês', label: 'Cingalês' },
            { valor: 'Cingaporeano', label: 'Cingaporeano' },
            { valor: 'Cipriota', label: 'Cipriota' },
            { valor: 'Colombiano', label: 'Colombiano' },
            { valor: 'Comorense', label: 'Comorense' },
            { valor: 'Congolês', label: 'Congolês' },
            { valor: 'Costarriquenho', label: 'Costarriquenho' },
            { valor: 'Croata', label: 'Croata' },
            { valor: 'Cubano', label: 'Cubano' },
            { valor: 'Dinamarquês', label: 'Dinamarquês' },
            { valor: 'Djibutiense', label: 'Djibutiense' },
            { valor: 'Dominicano', label: 'Dominicano' },
            { valor: 'Egípcio', label: 'Egípcio' },
            { valor: 'Emenita', label: 'Emenita' },
            { valor: 'Eritréia', label: 'Eritréia' },
            { valor: 'Eslovaco', label: 'Eslovaco' },
            { valor: 'Esloveno', label: 'Esloveno' },
            { valor: 'Espanhol', label: 'Espanhol' },
            { valor: 'Estrangeiro', label: 'Estrangeiro' },
            { valor: 'Etíope', label: 'Etíope' },
            { valor: 'Fijiano', label: 'Fijiano' },
            { valor: 'Filipino', label: 'Filipino' },
            { valor: 'Finlandês', label: 'Finlandês' },
            { valor: 'Francês', label: 'Francês' },
            { valor: 'Gabonês', label: 'Gabonês' },
            { valor: 'Gaitiano', label: 'Gaitiano' },
            { valor: 'Gambiano', label: 'Gambiano' },
            { valor: 'Ganense', label: 'Ganense' },
            { valor: 'Georgiano', label: 'Georgiano' },
            { valor: 'Gondurenho', label: 'Gondurenho' },
            { valor: 'Granadino', label: 'Granadino' },
            { valor: 'Grego', label: 'Grego' },
            { valor: 'Guatemalteco', label: 'Guatemalteco' },
            { valor: 'Guianense', label: 'Guianense' },
            { valor: 'Guiné-Equatoriano', label: 'Guiné-Equatoriano' },
            { valor: 'Guineano', label: 'Guineano' },
            { valor: 'Guineense', label: 'Guineense' },
            { valor: 'Holandês', label: 'Holandês' },
            { valor: 'Húngaro', label: 'Húngaro' },
            { valor: 'Indiano', label: 'Indiano' },
            { valor: 'Indonésio', label: 'Indonésio' },
            { valor: 'Inglês', label: 'Inglês' },
            { valor: 'Iraniano', label: 'Iraniano' },
            { valor: 'Iraquiano', label: 'Iraquiano' },
            { valor: 'Irlandês', label: 'Irlandês' },
            { valor: 'Islandês', label: 'Islandês' },
            { valor: 'Israelense', label: 'Israelense' },
            { valor: 'Italiano', label: 'Italiano' },
            { valor: 'Iugoslavo', label: 'Iugoslavo' },
            { valor: 'Jamaicano', label: 'Jamaicano' },
            { valor: 'Japonês', label: 'Japonês' },
            { valor: 'Jordaniano', label: 'Jordaniano' },
            { valor: 'Kiribatiano', label: 'Kiribatiano' },
            { valor: 'Kuwaitiano', label: 'Kuwaitiano' },
            { valor: 'Laociano', label: 'Laociano' },
            { valor: 'Leonês', label: 'Leonês' },
            { valor: 'Lesoto', label: 'Lesoto' },
            { valor: 'Letão', label: 'Letão' },
            { valor: 'Libanês', label: 'Libanês' },
            { valor: 'Liberiano', label: 'Liberiano' },
            { valor: 'Líbio', label: 'Líbio' },
            { valor: 'Liechtensteiniense', label: 'Liechtensteiniense' },
            { valor: 'Lituano', label: 'Lituano' },
            { valor: 'Luxemburguês', label: 'Luxemburguês' },
            { valor: 'Macedônio', label: 'Macedônio' },
            { valor: 'Malaio', label: 'Malaio' },
            { valor: 'Malauiano', label: 'Malauiano' },
            { valor: 'Maldívio', label: 'Maldívio' },
            { valor: 'Malgaxe', label: 'Malgaxe' },
            { valor: 'Malinês', label: 'Malinês' },
            { valor: 'Maltês', label: 'Maltês' },
            { valor: 'Marfinense', label: 'Marfinense' },
            { valor: 'Marroquino', label: 'Marroquino' },
            { valor: 'Marshallino', label: 'Marshallino' },
            { valor: 'Mauriciano', label: 'Mauriciano' },
            { valor: 'Mauritano', label: 'Mauritano' },
            { valor: 'Mexicano', label: 'Mexicano' },
            { valor: 'Micronésio', label: 'Micronésio' },
            { valor: 'Moçambicano', label: 'Moçambicano' },
            { valor: 'Moldávio', label: 'Moldávio' },
            { valor: 'Monegasco', label: 'Monegasco' },
            { valor: 'Mongol', label: 'Mongol' },
            { valor: 'Namibiano', label: 'Namibiano' },
            { valor: 'Naturalizado', label: 'Naturalizado' },
            { valor: 'Nauruano', label: 'Nauruano' },
            { valor: 'Neerlandês', label: 'Neerlandês' },
            { valor: 'Neozelandês', label: 'Neozelandês' },
            { valor: 'Nepalês', label: 'Nepalês' },
            { valor: 'Nicaragüense', label: 'Nicaragüense' },
            { valor: 'Nigeriano', label: 'Nigeriano' },
            { valor: 'Norte-Americano', label: 'Norte-Americano' },
            { valor: 'Norte-Coreano', label: 'Norte-Coreano' },
            { valor: 'Norueguês', label: 'Norueguês' },
            { valor: 'Omani', label: 'Omani' },
            { valor: 'Palauense', label: 'Palauense' },
            { valor: 'Palestino', label: 'Palestino' },
            { valor: 'Panamenho', label: 'Panamenho' },
            { valor: 'Papuásio', label: 'Papuásio' },
            { valor: 'Paquistanês', label: 'Paquistanês' },
            { valor: 'Paraguaio', label: 'Paraguaio' },
            { valor: 'Peruano', label: 'Peruano' },
            { valor: 'Polonês', label: 'Polonês' },
            { valor: 'Português', label: 'Português' },
            { valor: 'Queniano', label: 'Queniano' },
            { valor: 'Quirguiz', label: 'Quirguiz' },
            { valor: 'Romeno', label: 'Romeno' },
            { valor: 'Ruandês', label: 'Ruandês' },
            { valor: 'Salomônico', label: 'Salomônico' },
            { valor: 'Salvadorenho', label: 'Salvadorenho' },
            { valor: 'Samarinês', label: 'Samarinês' },
            { valor: 'Samoano', label: 'Samoano' },
            { valor: 'Santa-Lucense', label: 'Santa-Lucense' },
            { valor: 'São-Cristovense', label: 'São-Cristovense' },
            { valor: 'São-Tomense', label: 'São-Tomense' },
            { valor: 'São-Vicentino', label: 'São-Vicentino' },
            { valor: 'Saudita', label: 'Saudita' },
            { valor: 'Seichelense', label: 'Seichelense' },
            { valor: 'Senegalês', label: 'Senegalês' },
            { valor: 'Sírio', label: 'Sírio' },
            { valor: 'Somali', label: 'Somali' },
            { valor: 'Suazi', label: 'Suazi' },
            { valor: 'Sudanês', label: 'Sudanês' },
            { valor: 'Sueco', label: 'Sueco' },
            { valor: 'Suíço', label: 'Suíço' },
            { valor: 'Sul-Africano', label: 'Sul-Africano' },
            { valor: 'Sul-Coreano', label: 'Sul-Coreano' },
            { valor: 'Surinamês', label: 'Surinamês' },
            { valor: 'Tadjique', label: 'Tadjique' },
            { valor: 'Tailandês', label: 'Tailandês' },
            { valor: 'Taiuanês', label: 'Taiuanês' },
            { valor: 'Tanzaniano', label: 'Tanzaniano' },
            { valor: 'Tcheco', label: 'Tcheco' },
            { valor: 'Tobaguiano', label: 'Tobaguiano' },
            { valor: 'Togolês', label: 'Togolês' },
            { valor: 'Tonganês', label: 'Tonganês' },
            { valor: 'Tunisiano', label: 'Tunisiano' },
            { valor: 'Turcomano', label: 'Turcomano' },
            { valor: 'Tuvaluano', label: 'Tuvaluano' },
            { valor: 'Ucraniano', label: 'Ucraniano' },
            { valor: 'Ugandense', label: 'Ugandense' },
            { valor: 'Uruguaio', label: 'Uruguaio' },
            { valor: 'Uzbeque', label: 'Uzbeque' },
            { valor: 'Vanuatense', label: 'Vanuatense' },
            { valor: 'Venezuelano', label: 'Venezuelano' },
            { valor: 'Vietnamita', label: 'Vietnamita' },
            { valor: 'Zairense', label: 'Zairense' },
            { valor: 'Zambiano', label: 'Zambiano' },
            { valor: 'Zimbabuano', label: 'Zimbabuano' }
        ] },
        { chave: 'estado_civil', label: 'Estado civil', opcoes: [
            { valor: '', label: '-' },
            { valor: 'Solteiro', label: 'Solteiro' },
            { valor: 'Casado', label: 'Casado' },
            { valor: 'União Estável', label: 'União estável' },
            { valor: 'Divorciado', label: 'Divorciado' },
            { valor: 'Separado judicialmente', label: 'Separado judicialmente' },
            { valor: 'Viúvo', label: 'Viúvo' },
            { valor: 'Concubino', label: 'Concubino' },
            { valor: 'Amasiado', label: 'Amasiado' }
        ] },
        { chave: 'rg', label: 'RG (sem dígito)', tipo: 'text', max: 20, mascara: 'codigo' },
        // 🔴 Exigido por 20 certidões (11 do TJRS, 9 do TJBA) e é o campo que faltava: sem ele
        // elas ficavam INDISPONÍVEL para todo CPF, porque não havia caminho da tela até o alvo.
        // Curto de propósito — a origem do TJRS aceita 3 caracteres ("SSP"), e a fonte trunca.
        { chave: 'orgao_expedidor', label: 'Órgão expedidor', tipo: 'text', max: 20, mascara: 'codigo', placeholder: 'Ex.: SSP' },
        // 🔴 O formulário do TJRS NÃO marca a UF do RG como obrigatória, mas o servidor exige:
        // medido em 2026-09-21 no mesmo alvo — sem ela recusa, com ela emite. Sem este campo a
        // fonte devolvia a recusa genérica do tribunal, que o card traduz como "não significa
        // que exista processo" — ou seja, um INDISPONÍVEL causado por falha NOSSA.
        { chave: 'uf_rg', label: 'UF do RG', tipo: 'text', max: 2, mascara: 'uf', valida: 'uf' },
        { chave: 'rg_digito', label: 'Dígito do RG', tipo: 'text', max: 2, inputMode: 'numeric', mascara: 'digitos' },
        { chave: 'rg_expedicao', label: 'Expedição do RG', tipo: 'date' },
        { chave: 'cin_expedicao', label: 'Expedição da CIN', tipo: 'date' }
    ];

    // Índice por chave, para quem precisa do rótulo de um campo sem varrer os dois arrays.
    var PORCHAVE = {};
    CAMPOS_ALVO.forEach(function (c) { PORCHAVE[c.chave] = c; });
    // PF depois de ALVO e sem sobrescrever: `uf` mora nos dois arrays por herança do formulário
    // grande, e a definição que vale é a de ALVO ("UF da consulta", com o controle de lista).
    CAMPOS_PF.forEach(function (c) { if (!PORCHAVE[c.chave]) { PORCHAVE[c.chave] = c; } });

    /** Definição de um requisito, ou `null` se ele não tem campo desenhável. */
    function definicaoDe(chave) {
        return PORCHAVE[chave] || null;
    }

    /** Rótulo humano de um requisito. Sem definição, devolve a chave legível — nunca vazio. */
    function rotuloDe(chave) {
        var def = PORCHAVE[chave];

        return def ? def.label : String(chave || '').replace(/_/g, ' ');
    }

    /** A máscara declarada pelo campo (ou a identidade, para campo sem máscara). */
    function mascaraDe(chave) {
        var def = PORCHAVE[chave];

        return (def && MASCARAS[def.mascara]) || MASCARAS.texto;
    }

    /**
     * O problema do valor digitado, em uma frase, ou `''` quando está bom.
     *
     * 🔴 Ponto ÚNICO das duas telas — `/app/consultas` e o drawer do canvas. Enquanto a checagem
     * viveu dentro do render de cada uma, só a UF era verificada (e só na vitrine): o resto dos
     * campos ficava mudo até o POST, e o usuário lia um 422 genérico depois do clique em Executar,
     * longe do input que o causou. Em fonte paga é pior que um 422 — argumento fora de formato não
     * devolve erro na origem, devolve "não encontrado" DEPOIS de cobrar.
     *
     * Campo vazio nunca acusa: quem cobra preenchimento é o `*` do rótulo e o botão travado.
     */
    function validarCampo(chave, valor) {
        var def = PORCHAVE[chave];
        var fn = def && VALIDACOES[def.valida];
        var v = String(valor == null ? '' : valor).trim();

        if (!fn || v === '') { return ''; }

        return fn(v) || '';
    }

    // Máscaras visuais; a normalização do payload permanece em mascaraDe.
    function mascaraEntrada(chave, valor) {
        var v = String(valor || '');
        if (chave === 'documento') {
            if (!/^[\d.\/\-\s]*$/.test(v)) return v;
            var d = v.replace(/\D/g, '').slice(0, 14);
            if (d.length <= 11) return d.replace(/^(\d{3})(\d)/, '$1.$2')
                .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
                .replace(/(\d{3})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3-$4');
            return d.replace(/^(\d{2})(\d)/, '$1.$2')
                .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
                .replace(/(\d{2}\.\d{3}\.\d{3})(\d)/, '$1/$2')
                .replace(/(\/\d{4})(\d)/, '$1-$2');
        }
        if (chave === 'telefone') {
            var numero = v.replace(/\D/g, '');
            var internacional = /^\s*\+55/.test(v) || (numero.length > 11 && numero.indexOf('55') === 0);
            if (internacional) numero = numero.slice(2);
            numero = numero.slice(0, 11);
            var prefixo = internacional ? '+55 ' : '';
            if (!numero) return prefixo;
            if (numero.length <= 2) return prefixo + '(' + numero;
            var local = numero.slice(2);
            var corte = local.length > 8 ? 5 : 4;
            return prefixo + '(' + numero.slice(0, 2) + ') ' + local.slice(0, corte)
                + (local.length > corte ? '-' + local.slice(corte) : '');
        }
        var def = definicaoDe(chave);
        return mascaraDe(chave)(v).slice(0, (def && (def.maxLength || def.max)) || 200);
    }

    function aplicarMascaraEntrada(input, chave) {
        var antes = input.value;
        var posicao = input.selectionStart;
        var depois = mascaraEntrada(chave, antes);
        if (antes === depois) return;
        input.value = depois;
        if (posicao !== null && typeof input.setSelectionRange === 'function') {
            var relevantes = antes.slice(0, posicao).replace(/[^a-zA-Z0-9À-ÿ]/g, '').length;
            var cursor = 0;
            while (cursor < depois.length && relevantes > 0) {
                if (/[a-zA-Z0-9À-ÿ]/.test(depois[cursor])) relevantes--;
                cursor++;
            }
            if (posicao === antes.length) cursor = depois.length;
            input.setSelectionRange(cursor, cursor);
        }
    }

    window.CamposConsulta = {
        mascaraEntrada: mascaraEntrada,
        aplicarMascaraEntrada: aplicarMascaraEntrada,
        UFS: UFS,
        MASCARAS: MASCARAS,
        CAMPOS_ALVO: CAMPOS_ALVO,
        CAMPOS_PF: CAMPOS_PF,
        CHAVES_CAMPO_ALVO: CHAVES_CAMPO_ALVO,
        DATA_MINIMA: DATA_MINIMA,
        dataHojeIso: dataHojeIso,
        dataCivilValida: dataCivilValida,
        definicaoDe: definicaoDe,
        rotuloDe: rotuloDe,
        mascaraDe: mascaraDe,
        VALIDACOES: VALIDACOES,
        validarCampo: validarCampo,
    };
})();
