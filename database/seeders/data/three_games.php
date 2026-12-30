<?php

// Primera tanda de Refrán roto, Dos verdades y un verso y ¿Dónde queda?: 5 de cada uno. La cargan la migración y el seeder.

// Dos verdades y un verso. Cada ronda: [los 3 datos, cuál es el verso, la explicación].
$lies = fn (int $difficulty, string $tags, array ...$rounds) => [
    'difficulty' => $difficulty, 'tags' => $tags,
    'payload' => ['rounds' => array_map(fn ($r) => ['facts' => $r[0], 'lie' => $r[1], 'explanation' => $r[2]], $rounds)],
];

return [
    'proverb' => [
        ['difficulty' => 1, 'tags' => 'refranes', 'payload' => [
            'phrase' => 'Resulta preferible un ave sujeta que un centenar en pleno vuelo',
            'answer' => 'Más vale pájaro en mano que cien volando',
            'hints' => ['Habla de quedarse con lo seguro.', 'Empieza con "Más vale…".'],
        ]],
        ['difficulty' => 1, 'tags' => 'refranes', 'payload' => [
            'phrase' => 'Al equino obsequiado no se le inspecciona la dentadura',
            'answer' => 'A caballo regalado no se le miran los dientes',
            'hints' => ['Habla de recibir algo sin quejarse.', 'Empieza con "A caballo…".'],
        ]],
        ['difficulty' => 2, 'tags' => 'refranes', 'payload' => [
            'phrase' => 'El crustáceo que concilia el sueño es trasladado por el flujo del agua',
            'answer' => 'Camarón que se duerme se lo lleva la corriente',
            'hints' => ['Habla de no distraerse.', 'Empieza con "Camarón…".'],
        ]],
        ['difficulty' => 2, 'tags' => 'refranes', 'payload' => [
            'phrase' => 'En la vivienda del que forja metales, los utensilios para cortar son de madera',
            'answer' => 'En casa de herrero, cuchillo de palo',
            'hints' => ['Habla de que te falte justo lo que sabés hacer.', 'Empieza con "En casa de…".'],
        ]],
        ['difficulty' => 3, 'tags' => 'refranes', 'payload' => [
            'phrase' => 'Levantarse antes con frecuencia no adelanta la salida del sol',
            'answer' => 'No por mucho madrugar amanece más temprano',
            'hints' => ['Habla de que apurarse no siempre sirve.', 'Empieza con "No por mucho…".'],
        ]],
    ],
    'lies' => [
        $lies(1, 'animales,espacio,comida',
            [['Los pulpos tienen tres corazones', 'Los murciélagos son ciegos', 'Los bebés nacen con más huesos que los adultos'], 2,
                'Los murciélagos ven. Muchos, además, se ubican con el eco de sus chillidos.'],
            [['La Muralla China se ve a simple vista desde la Luna', 'En Venus, un día dura más que un año', 'En la Luna hay pelotas de golf'], 1,
                'Desde la Luna no se distingue. Las pelotas de golf las dejó el astronauta Alan Shepard en 1971.'],
            [['La banana es, para la botánica, una baya', 'El maní crece en los árboles', 'La papa es originaria de América del Sur'], 2,
                'El maní crece bajo tierra y es una legumbre, pariente de las arvejas.'],
        ),
        $lies(2, 'geografía,deportes',
            [['Ushuaia está más al sur que Ciudad del Cabo', 'El Aconcagua es la montaña más alta de América', 'Santa Cruz es la provincia argentina con más habitantes por kilómetro cuadrado'], 3,
                'Santa Cruz es de las menos pobladas: tiene poco más de un habitante por kilómetro cuadrado.'],
            [['El desierto más grande del mundo es el Sahara', 'Australia es más ancha que la Luna', 'Rusia tiene 11 husos horarios'], 1,
                'El más grande es la Antártida: un desierto es un lugar donde casi no llueve ni nieva. El Sahara es el más grande de los cálidos.'],
            [['Uruguay ganó el primer Mundial de fútbol', 'La maratón mide 42 kilómetros justos', 'El tenis de mesa es deporte olímpico'], 2,
                'Mide 42 kilómetros y 195 metros.'],
        ),
        $lies(2, 'cuerpo,historia,inventos',
            [['El fémur es el hueso más largo del cuerpo', 'Usamos solo el 10% del cerebro', 'Las huellas digitales de los gemelos idénticos son distintas'], 2,
                'Usamos todo el cerebro, aunque no todas las partes trabajen igual al mismo tiempo.'],
            [['Cleopatra vivió más cerca de la llegada a la Luna que de la construcción de la Gran Pirámide', 'La Universidad de Oxford es más antigua que el Imperio azteca', 'Napoleón medía menos de un metro y medio'], 3,
                'Medía cerca de 1,68, una altura normal para un francés de su época.'],
            [['Thomas Edison patentó el teléfono', 'La palabra birome viene de los apellidos Biró y Meyne', 'El velcro se inspiró en los abrojos que se pegan a la ropa'], 1,
                'El teléfono lo patentó Alexander Graham Bell, en 1876.'],
        ),
        $lies(2, 'animales,comida,espacio',
            [['Los avestruces esconden la cabeza en la arena cuando tienen miedo', 'Entre los caballitos de mar, el que queda embarazado es el macho', 'El corazón de un colibrí puede latir más de 1.000 veces por minuto'], 1,
                'Cuando hay peligro, corren o se echan contra el suelo. Bajan la cabeza para comer y para dar vuelta los huevos del nido.'],
            [['El tomate es, para la botánica, un fruto', 'El chocolate blanco no lleva pasta de cacao', 'Marco Polo llevó los fideos de China a Italia'], 3,
                'En Italia ya se comía pasta antes de que Marco Polo volviera de su viaje.'],
            [['El volcán más alto del sistema solar está en Marte', 'La luz del Sol tarda unos 8 minutos en llegar a la Tierra', 'Saturno es el único planeta con anillos'], 3,
                'Júpiter, Urano y Neptuno también tienen, pero son mucho más difíciles de ver.'],
        ),
        $lies(3, 'clima,cultura,monumentos',
            [['Un rayo calienta el aire a más temperatura que la superficie del Sol', 'El granizo se forma dentro de las nubes de tormenta', 'Un rayo nunca cae dos veces en el mismo lugar'], 3,
                'Puede caer muchas veces: el edificio Empire State recibe unos 20 por año.'],
            [['En Suiza hay cuatro idiomas nacionales', 'El español es el idioma con más hablantes nativos del mundo', 'El himno de España no tiene letra oficial'], 2,
                'El primero es el chino mandarín. El español viene segundo.'],
            [['La Torre de Pisa se empezó a inclinar siglos después de terminada', 'La Torre Eiffel crece unos centímetros en verano', 'La Estatua de la Libertad fue un regalo de Francia'], 1,
                'Se empezó a inclinar mientras la construían, cuando iban por los primeros pisos.'],
        ),
    ],
    'where' => [
        ['difficulty' => 1, 'tags' => 'américa', 'payload' => ['country' => 'Perú', 'hint' => 'Ahí se cultivan miles de variedades de papa.']],
        ['difficulty' => 1, 'tags' => 'oceanía', 'payload' => ['country' => 'Australia', 'hint' => 'Tiene más ovejas que personas.']],
        ['difficulty' => 2, 'tags' => 'europa', 'payload' => ['country' => 'Portugal', 'hint' => 'Dicen que su capital se levanta sobre siete colinas, y no es Roma.']],
        ['difficulty' => 2, 'tags' => 'áfrica', 'payload' => ['country' => 'Egipto', 'hint' => 'Casi toda su gente vive cerca de un mismo río.']],
        ['difficulty' => 3, 'tags' => 'europa', 'payload' => ['country' => 'Islandia', 'hint' => 'No tiene ejército, y casi toda su electricidad sale del agua y del calor de la tierra.']],
    ],
];
