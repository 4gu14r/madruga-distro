<?php

/*
|--------------------------------------------------------------------------
| Regras legadas de conversão de embalagens (compatibilidade com cadastros antigos)
|--------------------------------------------------------------------------
|
| Compatibilidade com conversões antigas que ainda não foram configuradas nos
| próprios produtos. Novas conversões devem ser cadastradas no formulário do
| produto avulso, escolhendo a embalagem correspondente e as unidades por embalagem.
| Essas relações cadastradas no produto têm prioridade sobre as regras deste arquivo.
|
| Como as conversões antigas descobrem o par "pacote -> unidade":
|   1. Só entram produtos das categorias listadas em 'categories'.
|   2. Pacote  = nome contém alguma palavra de 'pack_words'.
|      Unidade = nome contém alguma palavra de 'unit_words' (e nenhuma de pack_words).
|   3. O nome é normalizado (sem acento, minúsculo, "350 ml" vira "350ml") e as palavras
|      de pacote e de unidade são removidas. O que sobra é o "nome base" (marca, variação e volume).
|      Pacote e unidade com o MESMO nome base formam um par, em qualquer ordem de palavras.
|        "Caixinha Brahma Chopp 269ml"  ->  brahma chopp 269ml
|        "Brahma Chopp lata 269ml"      ->  brahma chopp 269ml   (par)
|   4. A quantidade de unidades por pacote vem de 'units_per_pack' ou de 'overrides'.
|
| Na dúvida o sistema NÃO converte (nunca chuta): pacote sem unidade correspondente,
| mais de uma unidade possível ou pacote sem quantidade definida ficam sem conversão.
| Para conferir o resultado contra o cadastro real:  php artisan packs:check
|
| Não adicione novas categorias, marcas ou quantidades aqui. Configure novos pares
| diretamente no cadastro do produto avulso.
*/

return [

    // Só produtos dessas categorias podem ser tratados como pacote ou unidade.
    // Isso evita falsos positivos como "Caixa de carvão", "Suco Caixinha" ou "Caixinha de seda".
    'categories' => ['Cerveja', 'Bebida Gaseificada'],

    // Palavras que indicam que o produto é um pacote fechado.
    'pack_words' => ['caixinha', 'caixa', 'pack', 'fardo'],

    // Palavras que indicam que o produto é a unidade avulsa.
    'unit_words' => ['long neck', 'lata', 'latao'],

    /*
    | Quantas unidades vêm em cada pacote.
    |
    | 'match' = palavras que precisam existir no NOME BASE do pacote (sem acento, minúsculas).
    | Vale a PRIMEIRA regra que bater: coloque as mais específicas antes das genéricas.
    | Pacote sem regra aqui não é convertido.
    */
    'units_per_pack' => [
        ['match' => ['heineken', '330ml'], 'units' => 6],
        ['match' => ['heineken', '269ml'], 'units' => 8],
        ['match' => ['budweiser', '269ml'], 'units' => 8],
        ['match' => ['amstel', '269ml'], 'units' => 12],
        ['match' => ['amstel', '350ml'], 'units' => 12],
        ['match' => ['original', '269ml'], 'units' => 15],
        ['match' => ['antarctica', '269ml'], 'units' => 15],
        ['match' => ['brahma', 'chopp', '269ml'], 'units' => 15],

        // PENDENTES: pacotes que já têm a unidade avulsa correspondente no cadastro e só
        // precisam da quantidade. Troque o 0 pelo número, tire o "//" do início da linha e salve.
        // (`php artisan packs:check` mostra o que ainda está pendente.)
        // ['match' => ['skol', '269ml'], 'units' => 0],               // Caixinha Skol 269ml
        // ['match' => ['itaipava', '269ml'], 'units' => 0],           // Caixinha Itaipava lata 269ml
        // ['match' => ['kaiser', '350ml'], 'units' => 0],             // Caixinha Kaiser Lata 350ml
        // ['match' => ['spaten', '350ml'], 'units' => 0],             // Caixinha Spaten 350ml
        // ['match' => ['spaten', '269ml'], 'units' => 0],             // Caixa Spaten Lata 269ml
        // ['match' => ['spaten', '330ml'], 'units' => 0],             // Pack Spaten Long Neck 330ml
        // ['match' => ['heineken', '350ml'], 'units' => 0],           // Caixinha Heineken 350ml
        // ['match' => ['budweiser', '350ml'], 'units' => 0],          // Caixa Budweiser Latão 350ml
        // ['match' => ['budweiser', '330ml'], 'units' => 0],          // Pack Budweiser 330ml
        // ['match' => ['stella', 'artois', '330ml'], 'units' => 0],   // Pack Stella Artois 330ml
        // ['match' => ['amstel', 'ultra', '275ml'], 'units' => 0],    // Pack Amstel Ultra Long Neck 275ml
        // ['match' => ['ice', 'leev'], 'units' => 0],                 // Pack Ice Leev Long Neck
    ],

    /*
    | Exceções para nomes que não se casam sozinhos (erro de digitação, volume faltando etc.).
    | 'pack' e 'unit' = nome COMPLETO do produto, como está cadastrado (a comparação ignora
    | maiúsculas, acentos e espaços extras).
    |
    | Exemplo:
    |   ['pack' => 'Caixinha Eisenbah lata 350ml', 'unit' => 'Eisenbahn lata 350ml', 'units' => 12],
    */
    'overrides' => [
    ],

];
