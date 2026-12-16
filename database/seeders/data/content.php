<?php

// Contenido de ejemplo: 2 semanas (2 desafíos por juego), con los payloads de la sección 5.
// Todo entra como approved. difficulty: 1 fácil, 2 media, 3 difícil.
return [
    'hangman' => [
        ['difficulty' => 2, 'tags' => 'fútbol', 'payload' => ['word' => 'Gambeta', 'category' => 'Fútbol', 'hint' => 'Lo que hacía Maradona para dejar rivales en el camino']],
        ['difficulty' => 2, 'tags' => 'comida', 'payload' => ['word' => 'Chimichurri', 'category' => 'Comida', 'hint' => 'No puede faltar en el asado']],
    ],
    'order' => [
        ['difficulty' => 2, 'tags' => 'fútbol,historia', 'payload' => [
            'instruction' => 'Ordená estos mundiales del más viejo al más nuevo',
            'items' => [
                ['label' => 'Mundial de Argentina', 'value' => 1978, 'value_display' => '1978'],
                ['label' => 'Mundial de México (el del gol a los ingleses)', 'value' => 1986, 'value_display' => '1986'],
                ['label' => 'Mundial de Corea-Japón', 'value' => 2002, 'value_display' => '2002'],
                ['label' => 'Mundial de Brasil', 'value' => 2014, 'value_display' => '2014'],
                ['label' => 'Mundial de Qatar', 'value' => 2022, 'value_display' => '2022'],
            ],
        ]],
        ['difficulty' => 2, 'tags' => 'geografía', 'payload' => [
            'instruction' => 'Ordená estas ciudades de la que tiene menos habitantes a la que tiene más',
            'items' => [
                ['label' => 'Ushuaia', 'value' => 82615, 'value_display' => '≈ 83 mil'],
                ['label' => 'San Luis', 'value' => 204019, 'value_display' => '≈ 204 mil'],
                ['label' => 'Neuquén', 'value' => 287787, 'value_display' => '≈ 288 mil'],
                ['label' => 'Mar del Plata', 'value' => 682605, 'value_display' => '≈ 683 mil'],
                ['label' => 'Rosario', 'value' => 1348725, 'value_display' => '≈ 1,35 millones'],
            ],
        ]],
    ],
    'code' => [
        ['difficulty' => 2, 'tags' => '', 'payload' => ['secret' => '4729']],
        ['difficulty' => 2, 'tags' => '', 'payload' => ['secret' => '1590']],
    ],
    'whois' => [
        ['difficulty' => 2, 'tags' => 'deporte', 'payload' => [
            'answer' => 'Manu Ginóbili', 'aliases' => ['Ginobili', 'Emanuel Ginobili', 'Manu'], 'category' => 'Deportista',
            'clues' => [
                'Nací en Bahía Blanca.',
                'Jugué casi toda mi carrera en un solo equipo de Estados Unidos.',
                'Gané 4 anillos de campeón.',
                'Fui medalla de oro en Atenas 2004.',
                'Mi apodo es una versión corta de mi nombre y usaba la camiseta 20 en los Spurs.',
            ],
        ]],
        ['difficulty' => 2, 'tags' => 'música', 'payload' => [
            'answer' => 'Mercedes Sosa', 'aliases' => ['La Negra Sosa', 'La Negra'], 'category' => 'Música',
            'clues' => [
                'Nací en San Miguel de Tucumán en 1935.',
                'Viví varios años en el exilio durante la dictadura.',
                'Gané varios premios Grammy Latinos.',
                'Hice famosa "Gracias a la vida" en todo el mundo.',
                'Me decían "La Negra".',
            ],
        ]],
    ],
    'emoji' => [
        ['difficulty' => 2, 'tags' => 'película', 'payload' => [
            'emojis' => '🦁👑🌅', 'answer' => 'El rey león', 'aliases' => ['Rey leon', 'The lion king'], 'category' => 'Película',
            'hints' => ['Es una película animada de Disney.', 'Hakuna matata.'],
        ]],
        ['difficulty' => 2, 'tags' => 'película,argentina', 'payload' => [
            'emojis' => '🔍👁️👁️🕵️‍♂️❓', 'answer' => 'El secreto de sus ojos', 'aliases' => ['Secreto de sus ojos'], 'category' => 'Película argentina',
            'hints' => ['Ganó el Oscar a mejor película extranjera.', 'Actúa Ricardo Darín.'],
        ]],
    ],
    'price' => [
        ['difficulty' => 2, 'tags' => 'súper', 'payload' => ['products' => [
            ['name' => 'Kilo de asado de tira', 'detail' => 'Carnicería de barrio en CABA', 'price_ars' => 13500, 'source' => 'Relevamiento propio (ejemplo)', 'source_date' => '2026-11-25'],
            ['name' => 'Docena de facturas', 'detail' => 'Panadería de barrio en CABA', 'price_ars' => 9800, 'source' => 'Relevamiento propio (ejemplo)', 'source_date' => '2026-11-25'],
            ['name' => 'Paquete de yerba de 1 kg', 'detail' => 'Marca líder, supermercado', 'price_ars' => 5200, 'source' => 'Relevamiento propio (ejemplo)', 'source_date' => '2026-11-25'],
        ]]],
        ['difficulty' => 2, 'tags' => 'salidas', 'payload' => ['products' => [
            ['name' => 'Entrada de cine 2D', 'detail' => 'Cadena grande, CABA, día de semana', 'price_ars' => 11000, 'source' => 'Relevamiento propio (ejemplo)', 'source_date' => '2026-11-25'],
            ['name' => 'Pizza grande de muzzarella', 'detail' => 'Pizzería tradicional en CABA', 'price_ars' => 16000, 'source' => 'Relevamiento propio (ejemplo)', 'source_date' => '2026-11-25'],
            ['name' => 'Boleto de colectivo', 'detail' => 'Tarifa mínima en AMBA con SUBE registrada', 'price_ars' => 1100, 'source' => 'Relevamiento propio (ejemplo)', 'source_date' => '2026-11-25'],
        ]]],
    ],
    'series' => require __DIR__.'/series.php',
    'connections' => [
        ['difficulty' => 2, 'tags' => 'fútbol,comida,clima', 'payload' => [
            'groups' => [
                ['name' => 'Equipos de fútbol argentinos', 'words' => ['Boca', 'River', 'Racing', 'Huracán'], 'level' => 1],
                ['name' => 'Cortes de carne', 'words' => ['Vacío', 'Entraña', 'Matambre', 'Lomo'], 'level' => 2],
                ['name' => 'Partes del cuerpo', 'words' => ['Codo', 'Rodilla', 'Hombro', 'Espalda'], 'level' => 3],
                ['name' => 'Fenómenos del clima', 'words' => ['Tormenta', 'Granizo', 'Ciclón', 'Niebla'], 'level' => 4],
            ],
            'trap_note' => 'Huracán parece del clima, pero va con los equipos. Lomo parece una parte del cuerpo, pero acá va con los cortes.',
        ]],
        ['difficulty' => 3, 'tags' => 'música,animales', 'payload' => [
            'groups' => [
                ['name' => 'Ritmos musicales', 'words' => ['Tango', 'Cumbia', 'Chacarera', 'Rock'], 'level' => 1],
                ['name' => 'Aves', 'words' => ['Hornero', 'Cóndor', 'Ñandú', 'Tero'], 'level' => 2],
                ['name' => 'Bandas de rock nacional', 'words' => ['Soda', 'Virus', 'Sumo', 'Serú'], 'level' => 3],
                ['name' => 'Cosas que se toman', 'words' => ['Mate', 'Fernet', 'Colectivo', 'Sol'], 'level' => 4],
            ],
            'trap_note' => 'Rock parece de las bandas, pero es un ritmo. Soda parece algo que se toma, pero va con las bandas.',
        ]],
    ],
];
