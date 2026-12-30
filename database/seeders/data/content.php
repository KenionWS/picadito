<?php

// Contenido de ejemplo: 2 semanas (2 desafíos por juego) más una tanda de emojis difíciles, con los payloads de la sección 5.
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
        ['difficulty' => 3, 'tags' => 'película,argentina', 'payload' => [
            'emojis' => '📖📖📖📖📖📖🐺', 'answer' => 'Relatos salvajes', 'aliases' => [], 'category' => 'Película argentina',
            'hints' => ['Son seis historias sin relación entre sí.', 'Un ingeniero se cansa de que la grúa le lleve el auto.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película,argentina', 'payload' => [
            'emojis' => '⏳⚰️🐎👵', 'answer' => 'Esperando la carroza', 'aliases' => [], 'category' => 'Película argentina',
            'hints' => ['Todo pasa en un domingo en familia.', 'Buscan a Mamá Cora.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película,navidad', 'payload' => [
            'emojis' => '🙋‍♂️💸👼', 'answer' => 'Mi pobre angelito', 'aliases' => ['Home alone'], 'category' => 'Película',
            'hints' => ['La familia viaja a París y se olvida de algo.', 'Un nene llena la casa de trampas para dos ladrones.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película,navidad', 'payload' => [
            'emojis' => '🪨⚰️🏢🎄', 'answer' => 'Duro de matar', 'aliases' => ['Die hard'], 'category' => 'Película',
            'hints' => ['Transcurre en Nochebuena, en una torre de Los Ángeles.', 'Bruce Willis la sufre descalzo.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película', 'payload' => [
            'emojis' => '🚫🚪🪹🏥', 'answer' => 'Atrapado sin salida', 'aliases' => ['Alguien voló sobre el nido del cucú'], 'category' => 'Película',
            'hints' => ['El título original habla de un nido.', 'Jack Nicholson termina en un psiquiátrico.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película', 'payload' => [
            'emojis' => '🐶🐶🛣️👔🩸', 'answer' => 'Perros de la calle', 'aliases' => ['Reservoir dogs'], 'category' => 'Película',
            'hints' => ['Los personajes se llaman como colores.', 'Es la primera película de Tarantino.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película', 'payload' => [
            'emojis' => '♾️✨🧠🗑️', 'answer' => 'Eterno resplandor de una mente sin recuerdos', 'aliases' => ['Eterno resplandor'], 'category' => 'Película',
            'hints' => ['Una pareja contrata un servicio muy raro para olvidarse.', 'Actúan Jim Carrey y Kate Winslet.'],
        ]],
        ['difficulty' => 3, 'tags' => 'película', 'payload' => [
            'emojis' => '🌀🐐👧🪖', 'answer' => 'El laberinto del fauno', 'aliases' => ['Laberinto del fauno'], 'category' => 'Película',
            'hints' => ['Transcurre en la España de la posguerra.', 'La dirigió Guillermo del Toro.'],
        ]],
        ['difficulty' => 3, 'tags' => 'canción,rock nacional', 'payload' => [
            'emojis' => '🎼🪶', 'answer' => 'De música ligera', 'aliases' => ['Música ligera'], 'category' => 'Canción',
            'hints' => ['Salió en un disco de 1990.', 'Con ella llegó el "gracias totales".'],
        ]],
        ['difficulty' => 3, 'tags' => 'canción,rock nacional', 'payload' => [
            'emojis' => '👹🍿', 'answer' => 'La bestia pop', 'aliases' => ['Bestia pop'], 'category' => 'Canción',
            'hints' => ['Es de un disco de 1985.', 'La cantaba el Indio Solari.'],
        ]],
        ['difficulty' => 3, 'tags' => 'canción,rock nacional', 'payload' => [
            'emojis' => '⏰✖️🔟✖️🔟✖️🔟', 'answer' => 'Mil horas', 'aliases' => ['1000 horas'], 'category' => 'Canción',
            'hints' => ['Hay que hacer la cuenta.', 'Es de Los Abuelos de la Nada.'],
        ]],
        ['difficulty' => 3, 'tags' => 'canción,rock nacional', 'payload' => [
            'emojis' => '🕚🕕🌹☕', 'answer' => '11 y 6', 'aliases' => ['Once y seis'], 'category' => 'Canción',
            'hints' => ['Cuenta la historia de dos chicos de la calle.', 'Es de Fito Páez.'],
        ]],
        ['difficulty' => 3, 'tags' => 'canción,rock nacional', 'payload' => [
            'emojis' => '🪟🗽👀', 'answer' => 'Persiana americana', 'aliases' => [], 'category' => 'Canción',
            'hints' => ['Va de alguien que espía.', 'Es de Soda Stereo.'],
        ]],
        ['difficulty' => 3, 'tags' => 'serie,argentina', 'payload' => [
            'emojis' => '🎭🎭🎭🎭🤝💼', 'answer' => 'Los simuladores', 'aliases' => ['Simuladores'], 'category' => 'Serie argentina',
            'hints' => ['Son cuatro socios que resuelven problemas ajenos.', 'Santos, Ravenna, Medina y Lamponne.'],
        ]],
        ['difficulty' => 3, 'tags' => 'libro,argentina', 'payload' => [
            'emojis' => '🪨1️⃣2️⃣3️⃣☁️', 'answer' => 'Rayuela', 'aliases' => [], 'category' => 'Libro',
            'hints' => ['Se puede leer en más de un orden.', 'Lo escribió Julio Cortázar.'],
        ]],
        ['difficulty' => 3, 'tags' => 'libro', 'payload' => [
            'emojis' => '💯🎂🧍🦋', 'answer' => 'Cien años de soledad', 'aliases' => ['100 años de soledad'], 'category' => 'Libro',
            'hints' => ['Sigue a varias generaciones de una misma familia.', 'Transcurre en Macondo.'],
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
    ...require __DIR__.'/three_games.php',
];
