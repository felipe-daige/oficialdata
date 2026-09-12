<?php

namespace App\Services\Consultas\SajCertidoes;

/**
 * Tabela de nacionalidades do `www2.tjal.jus.br/sco` — nome do portal => código do portal.
 *
 * 🔴 **Não é dedução: cada par veio do próprio servidor.** Lida em 2026-09-12 pelo
 * `/sco/AjaxServlet.ajax` que a lupa do campo chama (`property=deNacionalidade`), aceitando só a
 * resposta cujo nome volta IDÊNTICO ao pedido. Os códigos não seguem a ordem alfabética
 * ("Brasileira" é o 27º nome e tem código 1; "Argentino" é o 10º e tem 11), então nenhum pode ser
 * inferido de outro. O `1` = brasileira está provado também pelo eco da certidão 004944186.
 *
 * ⚠️ **191 de 195.** Faltam Americano, Equatoriano, Russo e Turco: a busca do portal é por TRECHO,
 * e cada um tem um primo que o contém (Norte-Americano, Guiné-Equatoriano, Bielorrusso,
 * Turcomano), então o servidor responde "Mais de um registro encontrado". Só a grade da lupa os
 * separa. Enquanto faltarem, alvo dessas nacionalidades é RECUSADO antes de cobrar.
 *
 * A chave é o nome sem acento e em minúsculas; o rótulo exibido é o do portal, com a grafia dele
 * (inclusive "Brasileira" no feminino ao lado de "Argentino" no masculino — é assim que a tabela
 * do tribunal está, e é o que sai impresso na certidão).
 */
final class NacionalidadesTjal
{
    public const CODIGOS = [
        'afegane' => '2',  // Afegane
        'albanes' => '4',  // Albanês
        'alemao' => '5',  // Alemão
        'andorrano' => '6',  // Andorrano
        'angolano' => '7',  // Angolano
        'antiguano' => '8',  // Antiguano
        'arabe' => '56',  // Árabe
        'argelino' => '10',  // Argelino
        'argentino' => '11',  // Argentino
        'armenio' => '12',  // Armênio
        'australiano' => '13',  // Australiano
        'austriaco' => '14',  // Austríaco
        'azerbaidjano' => '15',  // Azerbaidjano
        'bahamense' => '16',  // Bahamense
        'barbadiano' => '18',  // Barbadiano
        'bareinito' => '19',  // Bareinito
        'belga' => '21',  // Belga
        'belizenho' => '22',  // Belizenho
        'bengales' => '17',  // Bengalês
        'beninense' => '23',  // Beninense
        'betchuano' => '26',  // Betchuano
        'bielorrusso' => '20',  // Bielorrusso
        'birmanes' => '124',  // Birmanês
        'boliviano' => '24',  // Boliviano
        'bosnio' => '25',  // Bósnio
        'brasileira' => '1',  // Brasileira
        'britanico' => '149',  // Britânico
        'bruneano' => '27',  // Bruneano
        'bulgaro' => '28',  // Búlgaro
        'burquinense' => '29',  // Burquinense
        'burundines' => '30',  // Burundinês
        'butanes' => '31',  // Butanês
        'cabo-verdiano' => '32',  // Cabo-Verdiano
        'camarones' => '33',  // Camaronês
        'cambojano' => '34',  // Cambojano
        'canadense' => '35',  // Canadense
        'cascais' => '198',  // Cascais
        'catariano' => '36',  // Catariano
        'cazaque' => '37',  // Cazaque
        'centro-africano' => '150',  // Centro-Africano
        'chadiano' => '38',  // Chadiano
        'chileno' => '39',  // Chileno
        'chines' => '40',  // Chinês
        'cingales' => '166',  // Cingalês
        'cingaporeano' => '42',  // Cingaporeano
        'cipriota' => '41',  // Cipriota
        'colombiano' => '43',  // Colombiano
        'comorense' => '87',  // Comorense
        'congoles' => '44',  // Congolês
        'costarriquenho' => '48',  // Costarriquenho
        'croata' => '49',  // Croata
        'cubano' => '50',  // Cubano
        'dinamarques' => '51',  // Dinamarquês
        'djibutiense' => '52',  // Djibutiense
        'dominicano' => '53',  // Dominicano
        'egipcio' => '54',  // Egípcio
        'emenita' => '86',  // Emenita
        'eritreia' => '58',  // Eritréia
        'eslovaco' => '59',  // Eslovaco
        'esloveno' => '60',  // Esloveno
        'espanhol' => '61',  // Espanhol
        'estrangeiro' => '194',  // Estrangeiro
        'etiope' => '64',  // Etíope
        'fijiano' => '66',  // Fijiano
        'filipino' => '67',  // Filipino
        'finlandes' => '68',  // Finlandês
        'frances' => '70',  // Francês
        'gabones' => '71',  // Gabonês
        'gaitiano' => '82',  // Gaitiano
        'gambiano' => '72',  // Gambiano
        'ganense' => '73',  // Ganense
        'georgiano' => '74',  // Georgiano
        'gondurenho' => '84',  // Gondurenho
        'granadino' => '75',  // Granadino
        'grego' => '76',  // Grego
        'guatemalteco' => '77',  // Guatemalteco
        'guianense' => '78',  // Guianense
        'guine-equatoriano' => '80',  // Guiné-Equatoriano
        'guineano' => '79',  // Guineano
        'guineense' => '81',  // Guineense
        'holandes' => '192',  // Holandês
        'hungaro' => '85',  // Húngaro
        'indiano' => '90',  // Indiano
        'indonesio' => '91',  // Indonésio
        'ingles' => '195',  // Inglês
        'iraniano' => '92',  // Iraniano
        'iraquiano' => '93',  // Iraquiano
        'irlandes' => '94',  // Irlandês
        'islandes' => '95',  // Islandês
        'israelense' => '96',  // Israelense
        'italiano' => '97',  // Italiano
        'iugoslavo' => '98',  // Iugoslavo
        'jamaicano' => '99',  // Jamaicano
        'japones' => '100',  // Japonês
        'jordaniano' => '101',  // Jordaniano
        'kiribatiano' => '102',  // Kiribatiano
        'kuwaitiano' => '103',  // Kuwaitiano
        'laociano' => '104',  // Laociano
        'leones' => '162',  // Leonês
        'lesoto' => '105',  // Lesoto
        'letao' => '106',  // Letão
        'libanes' => '107',  // Libanês
        'liberiano' => '108',  // Liberiano
        'libio' => '109',  // Líbio
        'liechtensteiniense' => '110',  // Liechtensteiniense
        'lituano' => '111',  // Lituano
        'luxemburgues' => '112',  // Luxemburguês
        'macedonio' => '113',  // Macedônio
        'malaio' => '115',  // Malaio
        'malauiano' => '116',  // Malauiano
        'maldivio' => '117',  // Maldívio
        'malgaxe' => '114',  // Malgaxe
        'malines' => '118',  // Malinês
        'maltes' => '119',  // Maltês
        'marfinense' => '47',  // Marfinense
        'marroquino' => '120',  // Marroquino
        'marshallino' => '88',  // Marshallino
        'mauriciano' => '121',  // Mauriciano
        'mauritano' => '122',  // Mauritano
        'mexicano' => '123',  // Mexicano
        'micronesio' => '125',  // Micronésio
        'mocambicano' => '126',  // Moçambicano
        'moldavio' => '127',  // Moldávio
        'monegasco' => '128',  // Monegasco
        'mongol' => '129',  // Mongol
        'namibiano' => '130',  // Namibiano
        'naturalizado' => '193',  // Naturalizado
        'nauruano' => '131',  // Nauruano
        'neerlandes' => '83',  // Neerlandês
        'neozelandes' => '136',  // Neozelandês
        'nepales' => '132',  // Nepalês
        'nicaraguense' => '133',  // Nicaragüense
        'nigeriano' => '134',  // Nigeriano
        'norte-americano' => '62',  // Norte-Americano
        'norte-coreano' => '45',  // Norte-Coreano
        'noruegues' => '135',  // Norueguês
        'omani' => '137',  // Omani
        'palauense' => '138',  // Palauense
        'palestino' => '139',  // Palestino
        'panamenho' => '140',  // Panamenho
        'papuasio' => '141',  // Papuásio
        'paquistanes' => '142',  // Paquistanês
        'paraguaio' => '143',  // Paraguaio
        'peruano' => '144',  // Peruano
        'polones' => '145',  // Polonês
        'portugues' => '146',  // Português
        'queniano' => '147',  // Queniano
        'quirguiz' => '148',  // Quirguiz
        'romeno' => '153',  // Romeno
        'ruandes' => '154',  // Ruandês
        'salomonico' => '89',  // Salomônico
        'salvadorenho' => '55',  // Salvadorenho
        'samarines' => '156',  // Samarinês
        'samoano' => '155',  // Samoano
        'santa-lucense' => '157',  // Santa-Lucense
        'sao-cristovense' => '158',  // São-Cristovense
        'sao-tomense' => '159',  // São-Tomense
        'sao-vicentino' => '160',  // São-Vicentino
        'saudita' => '9',  // Saudita
        'seichelense' => '163',  // Seichelense
        'senegales' => '161',  // Senegalês
        'sirio' => '164',  // Sírio
        'somali' => '165',  // Somali
        'suazi' => '167',  // Suazi
        'sudanes' => '168',  // Sudanês
        'sueco' => '169',  // Sueco
        'suico' => '170',  // Suíço
        'sul-africano' => '3',  // Sul-Africano
        'sul-coreano' => '46',  // Sul-Coreano
        'surinames' => '171',  // Surinamês
        'tadjique' => '172',  // Tadjique
        'tailandes' => '173',  // Tailandês
        'taiuanes' => '69',  // Taiuanês
        'tanzaniano' => '174',  // Tanzaniano
        'tcheco' => '152',  // Tcheco
        'tobaguiano' => '177',  // Tobaguiano
        'togoles' => '175',  // Togolês
        'tonganes' => '176',  // Tonganês
        'tunisiano' => '178',  // Tunisiano
        'turcomano' => '179',  // Turcomano
        'tuvaluano' => '181',  // Tuvaluano
        'ucraniano' => '182',  // Ucraniano
        'ugandense' => '183',  // Ugandense
        'uruguaio' => '184',  // Uruguaio
        'uzbeque' => '185',  // Uzbeque
        'vanuatense' => '186',  // Vanuatense
        'venezuelano' => '187',  // Venezuelano
        'vietnamita' => '188',  // Vietnamita
        'zairense' => '189',  // Zairense
        'zambiano' => '190',  // Zambiano
        'zimbabuano' => '191',  // Zimbabuano
    ];
}
