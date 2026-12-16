<?php

namespace App\Telegram;

/**
 * Arma los casos de ¿Quién miente? Un caso es {story, names, says, liars: cuántos mienten, guilty}. says tiene lo que dice
 * cada uno: [tipo, sobre quién, sobre quién más]. Se prueban al azar hasta dar con uno que tenga una sola solución.
 *
 * Tipos: no (yo no fui), was (fue A), not (A no fue), or (fue A o B), lies (A miente), honest (A dice la verdad).
 */
final class LiarCases
{
    /** Por caso: [sospechosos, cuántos mienten (uno al azar), tipos de frase]. */
    private const LEVELS = [
        [3, [1], ['no', 'was', 'was', 'not']],
        [4, [1, 3], ['no', 'was', 'not', 'or']],
        [4, [2], ['no', 'was', 'not', 'or', 'lies', 'lies', 'honest']],
    ];

    private const NAMES = ['Ana', 'Beto', 'Caro', 'Dani', 'Ema', 'Fede', 'Gaby', 'Hugo', 'Inés', 'Juan', 'Lola', 'Mati', 'Nico', 'Olga', 'Pablo', 'Rita', 'Santi', 'Tere', 'Vicky', 'Walter'];

    private const STORIES = [
        'Alguien se comió la última empanada.',
        'Alguien terminó el dulce de leche y guardó el frasco vacío en la heladera.',
        'Alguien lavó el mate con detergente.',
        'Alguien rompió el vidrio del vecino con la pelota.',
        'Alguien contó el final de la serie en el grupo.',
        'Alguien se llevó el paraguas que no era suyo.',
        'Alguien apagó el despertador de toda la casa.',
        'Alguien usó la última hoja de papel higiénico y no avisó.',
        'Alguien se quedó con el vuelto de la picada.',
        'Alguien dejó la puerta abierta y se escapó el perro.',
        'Alguien cantó envido sin tener nada y se perdió el partido.',
        'Alguien se comió la frutilla de la torta antes de las velitas.',
        'Alguien mandó un audio de ocho minutos al grupo del trabajo.',
        'Alguien puso el aire en 16 grados y escondió el control.',
        'Alguien se olvidó de comprar el carbón para el asado.',
        'Alguien regaló el mismo regalo que había recibido.',
        'Alguien volcó el café arriba del teclado y se hizo el distraído.',
        'Alguien se sentó en la silla del cumpleaños y la rompió.',
        'Alguien cambió la clave del wifi sin avisar.',
        'Alguien tiró las llaves de casa a la basura.',
    ];

    /** @return list<array{story:string,names:string[],says:list<array>,liars:int,guilty:int}> */
    public static function generate(): array
    {
        $names = self::NAMES;
        $stories = self::STORIES;
        shuffle($names);
        shuffle($stories);

        $cases = [];
        foreach (self::LEVELS as $i => $level) {
            $cases[] = self::one($level, $stories[$i], array_splice($names, 0, $level[0]));
        }

        return $cases;
    }

    /** Todas las maneras en que cierra el caso: [quién fue, quiénes mienten]. @return list<array{0:int,1:int[]}> */
    public static function solve(array $says, int $liars): array
    {
        $n = count($says);
        $found = [];
        for ($guilty = 0; $guilty < $n; $guilty++) {
            for ($mask = 0; $mask < 1 << $n; $mask++) {
                $lying = array_values(array_filter(range(0, $n - 1), fn ($i) => $mask >> $i & 1));
                if (count($lying) !== $liars) {
                    continue;
                }
                foreach ($says as $i => $statement) {
                    if (self::holds($statement, $i, $guilty, $lying) === in_array($i, $lying, true)) {
                        continue 2;
                    }
                }
                $found[] = [$guilty, $lying];
            }
        }

        return $found;
    }

    /** Si ese sospechoso dijo la verdad. */
    public static function isTrue(array $case, int $person): bool
    {
        return ! in_array($person, self::solve($case['says'], $case['liars'])[0][1], true);
    }

    public static function say(array $case, int $person): string
    {
        [$type, $a, $b] = $case['says'][$person] + [null, null, null];
        $a = $case['names'][$a] ?? '';
        $b = $case['names'][$b] ?? '';

        return '"'.match ($type) {
            'no' => 'Yo no fui.',
            'was' => "Fue $a.",
            'not' => "$a no fue.",
            'or' => "Fue $a o fue $b.",
            'lies' => "$a miente.",
            'honest' => "$a dice la verdad.",
        }.'"';
    }

    private static function holds(array $statement, int $speaker, int $guilty, array $lying): bool
    {
        [$type, $a, $b] = $statement + [null, null, null];

        return match ($type) {
            'no' => $guilty !== $speaker,
            'was' => $guilty === $a,
            'not' => $guilty !== $a,
            'or' => $guilty === $a || $guilty === $b,
            'lies' => in_array($a, $lying, true),
            'honest' => ! in_array($a, $lying, true),
        };
    }

    private static function one(array $level, string $story, array $names): array
    {
        [$people, $liarOptions, $types] = $level;
        while (true) {
            $liars = $liarOptions[array_rand($liarOptions)];
            $says = array_map(function ($speaker) use ($people, $types) {
                $others = array_values(array_diff(range(0, $people - 1), [$speaker]));
                shuffle($others);
                $type = $types[array_rand($types)];

                return [$type, ...array_slice($others, 0, ['no' => 0, 'or' => 2][$type] ?? 1)];
            }, range(0, $people - 1));

            if (! self::isInteresting($says, $types)) {
                continue;
            }
            $solutions = self::solve($says, $liars);
            if (count($solutions) === 1) {
                return ['story' => $story, 'names' => $names, 'says' => $says, 'liars' => $liars, 'guilty' => $solutions[0][0]];
            }
        }
    }

    /** Frases variadas y, si el caso admite hablar de las mentiras ajenas, que alguien lo haga. */
    private static function isInteresting(array $says, array $types): bool
    {
        $used = array_count_values(array_column($says, 0));
        $aboutOthers = ($used['lies'] ?? 0) + ($used['honest'] ?? 0);

        return max($used) <= 2
            && (! in_array('lies', $types, true) || ($aboutOthers > 0 && $aboutOthers < count($says)))
            && count(array_unique(array_map('json_encode', array_filter($says, fn ($s) => $s[0] !== 'no')))) === count($says) - ($used['no'] ?? 0);
    }
}
