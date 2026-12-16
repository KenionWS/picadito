<?php

// Palabra en común: 5 rondas por día, de la más fácil a la más difícil. Lo carga la migración.
// Cada fila: [las tres palabras, la que va con todas, por qué, otras respuestas válidas].
$day = fn (array ...$rounds) => ['rounds' => array_map(fn ($r) => [
    'words' => $r[0], 'answer' => $r[1], 'explanation' => $r[2], 'aliases' => $r[3] ?? [],
], $rounds)];

return [
    $day(
        [['Luna', 'Abeja', 'Pote'], 'Miel', 'Luna de miel, la abeja la hace y viene en pote.'],
        [['Newton', 'Adán', 'Blancanieves'], 'Manzana', 'A los tres les cambió la vida una manzana.'],
        [['Jirafa', 'Botella', 'Camisa'], 'Cuello', 'Las tres tienen cuello.'],
        [['Dulce', 'Café', 'Dientes'], 'Leche', 'Dulce de leche, café con leche y dientes de leche.'],
        [['Aguja', 'Huracán', 'Cerradura'], 'Ojo', 'El ojo de la aguja, el del huracán y el de la cerradura.'],
    ),
    $day(
        [['Termo', 'Bombilla', 'Yerba'], 'Mate', 'Todo lo que hace falta para un mate.'],
        [['Cabeza', 'Diente', 'Pan'], 'Ajo', 'Cabeza de ajo, diente de ajo y pan de ajo.'],
        [['Copa', 'Vuelta', 'Mapa'], 'Mundo', 'La Copa del Mundo, la vuelta al mundo y el mapa del mundo.', ['Mundial', 'Mundi']],
        [['Iris', 'Flecha', 'Violín'], 'Arco', 'Arco iris, arco y flecha, y el arco con que se toca el violín.'],
        [['Rey', 'Cerveza', 'Dentista'], 'Corona', 'La del rey, la marca de cerveza y la que pone el dentista.'],
    ),
    $day(
        [['Payaso', 'Trapecio', 'Carpa'], 'Circo', 'Los tres están en el circo.'],
        [['Ruedas', 'Playa', 'Eléctrica'], 'Silla', 'Silla de ruedas, silla de playa y silla eléctrica.'],
        [['Vampiro', 'Donante', 'Morcilla'], 'Sangre', 'Uno la toma, otro la da y la morcilla se hace con sangre.'],
        [['Árbol', 'Cuaderno', 'Afeitar'], 'Hoja', 'Hoja de árbol, hoja de cuaderno y hoja de afeitar.'],
        [['Pegar', 'Novia', 'Piano'], 'Cola', 'La cola de pegar, la del vestido de novia y el piano de cola.'],
    ),
    $day(
        [['Ratón', 'Pizza', 'Rallador'], 'Queso', 'Al ratón le gusta, la pizza lo lleva y el rallador lo ralla.', ['Muzzarella', 'Mozzarella']],
        [['Hombre', 'Tela', 'Ocho patas'], 'Araña', 'El Hombre Araña, la tela de araña y sus ocho patas.'],
        [['Hotel', 'Mar', 'Cielo'], 'Estrella', 'Los hoteles se miden en estrellas, hay estrellas de mar y en el cielo.'],
        [['Puerta', 'Gas', 'Inglesa'], 'Llave', 'La llave de la puerta, la del gas y la llave inglesa.'],
        [['Árbol', 'Muela', 'Cuadrada'], 'Raíz', 'La del árbol, la de la muela y la raíz cuadrada.'],
    ),
    $day(
        [['Velitas', 'Torta', 'Regalo'], 'Cumpleaños', 'Las tres cosas están en un cumpleaños.', ['Cumple']],
        [['Terráqueo', 'Aerostático', 'Chicle'], 'Globo', 'Globo terráqueo, globo aerostático y el globo que hacés con el chicle.'],
        [['Libro', 'Olla', 'Empanada'], 'Tapa', 'La tapa del libro, la de la olla y la de la empanada.'],
        [['Buena', 'Media', 'Bodas'], 'Noche', 'Nochebuena, medianoche y noche de bodas.'],
        [['Guitarra', 'Dentista', 'Feriado'], 'Puente', 'El puente de la guitarra, el que pone el dentista y el feriado puente.'],
    ),
    $day(
        [['Barco', 'Torta', 'Apagón'], 'Vela', 'La vela del barco, la de la torta y la que prendés en un apagón.'],
        [['Dedo', 'Saturno', 'Frodo'], 'Anillo', 'Va en el dedo, rodea a Saturno y Frodo tenía que destruir uno.'],
        [['Pesca', 'Arco', 'Social'], 'Red', 'La red de pesca, la del arco y la red social.'],
        [['Herradura', 'Ajedrez', 'Fuerza'], 'Caballo', 'La herradura es del caballo, hay uno en el ajedrez y los motores se miden en caballos de fuerza.'],
        [['Subte', 'Lobo', 'Riachuelo'], 'Boca', 'Boca de subte, boca de lobo y el barrio de La Boca, junto al Riachuelo.'],
    ),
    $day(
        [['Viento', 'Hilo', 'Cola'], 'Barrilete', 'El barrilete tiene cola e hilo, y lo levanta el viento.', ['Cometa']],
        [['Media', 'Jugo', 'Ombligo'], 'Naranja', 'Media naranja, jugo de naranja y la naranja de ombligo.'],
        [['Nieve', 'Cristal', 'Billar'], 'Bola', 'Bola de nieve, bola de cristal y bola de billar.'],
        [['Mesa', 'Gallo', 'Pirata'], 'Pata', 'La pata de la mesa, la pata de gallo y la pata de palo del pirata.'],
        [['Plaza', 'Plata', 'Suplentes'], 'Banco', 'El banco de la plaza, el que guarda la plata y el de suplentes.'],
    ),
    $day(
        [['Sol', 'Contacto', 'Aumento'], 'Lentes', 'Lentes de sol, de contacto y con aumento.', ['Anteojos', 'Gafas']],
        [['Cráter', 'Llena', 'Hombre lobo'], 'Luna', 'La Luna tiene cráteres, y el hombre lobo aparece con luna llena.'],
        [['Bolsa', 'Salto', 'Vaso'], 'Agua', 'Bolsa de agua, salto de agua y vaso de agua.'],
        [['Guitarra', 'Reloj', 'Saltar'], 'Cuerda', 'La guitarra tiene cuerdas, al reloj se le da cuerda y se salta la cuerda.'],
        [['Escuela', 'Música', 'Diario'], 'Nota', 'La que te ponen en la escuela, la musical y la del diario.'],
    ),
    $day(
        [['Toro', 'Diablo', 'Unicornio'], 'Cuerno', 'Los tres tienen cuernos: el unicornio, uno solo.'],
        [['Helado', 'Tránsito', 'Geometría'], 'Cono', 'El del helado, el naranja del tránsito y el de la clase de geometría.'],
        [['Piano', 'Computadora', 'Celular'], 'Teclado', 'Los tres tienen teclado.', ['Tecla', 'Teclas']],
        [['Billetera', 'Medalla', 'Río'], 'Plata', 'La de la billetera, la medalla de plata y el Río de la Plata.'],
        [['Libro', 'Burro', 'Sándwich'], 'Lomo', 'El lomo del libro, el del burro y el sándwich de lomo.'],
    ),
];
