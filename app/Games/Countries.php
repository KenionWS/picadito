<?php

namespace App\Games;

use App\Support\TextNormalizer;

/** Los países de ¿Dónde queda?: reconocer el que escribieron, y a qué distancia y para qué lado queda uno de otro. */
final class Countries
{
    /** nombre => [latitud, longitud, otras formas de decirlo]. Es un punto más o menos al centro de cada país. */
    private const ALL = [
        // América
        'Argentina' => [-35.4, -65.2], 'Bolivia' => [-16.7, -64.7], 'Brasil' => [-10.8, -53.1], 'Chile' => [-35.7, -71.5],
        'Colombia' => [3.9, -73.1], 'Ecuador' => [-1.4, -78.8], 'Guyana' => [4.8, -59.0], 'Paraguay' => [-23.2, -58.4],
        'Perú' => [-9.2, -74.4], 'Surinam' => [4.1, -55.9], 'Uruguay' => [-32.8, -56.0], 'Venezuela' => [7.1, -66.2],
        'Belice' => [17.2, -88.7], 'Costa Rica' => [10.0, -84.2], 'El Salvador' => [13.7, -88.9], 'Guatemala' => [15.7, -90.4],
        'Honduras' => [14.8, -86.6], 'Nicaragua' => [12.8, -85.0], 'Panamá' => [8.5, -80.1], 'México' => [23.9, -102.5, 'mejico'],
        'Canadá' => [61.4, -98.3], 'Estados Unidos' => [39.8, -98.6, 'eeuu', 'ee uu', 'usa', 'estados unidos de america', 'eua'],
        'Antigua y Barbuda' => [17.1, -61.8], 'Bahamas' => [24.3, -76.6], 'Barbados' => [13.2, -59.6], 'Cuba' => [21.6, -79.0],
        'Dominica' => [15.4, -61.4], 'Granada' => [12.1, -61.7], 'Haití' => [18.9, -72.7], 'Jamaica' => [18.2, -77.3],
        'República Dominicana' => [18.9, -70.5, 'dominicana', 'rep dominicana'], 'San Cristóbal y Nieves' => [17.3, -62.7],
        'San Vicente y las Granadinas' => [13.2, -61.2, 'san vicente'], 'Santa Lucía' => [13.9, -61.0],
        'Trinidad y Tobago' => [10.5, -61.3, 'trinidad'],
        // Europa
        'Albania' => [41.1, 20.0], 'Alemania' => [51.1, 10.4], 'Andorra' => [42.5, 1.6], 'Austria' => [47.6, 14.1],
        'Bélgica' => [50.6, 4.6], 'Bielorrusia' => [53.5, 28.0, 'belarus'], 'Bosnia y Herzegovina' => [44.2, 17.8, 'bosnia', 'bosnia herzegovina'],
        'Bulgaria' => [42.8, 25.2], 'Chipre' => [35.0, 33.0], 'Croacia' => [45.1, 16.4], 'Dinamarca' => [56.0, 10.0],
        'Eslovaquia' => [48.7, 19.5], 'Eslovenia' => [46.1, 14.8], 'España' => [40.2, -3.6], 'Estonia' => [58.7, 25.5],
        'Finlandia' => [64.5, 26.3], 'Francia' => [46.6, 2.5], 'Grecia' => [39.1, 23.0], 'Hungría' => [47.2, 19.4],
        'Irlanda' => [53.2, -8.1], 'Islandia' => [65.0, -18.6], 'Italia' => [42.8, 12.1], 'Kosovo' => [42.6, 20.9],
        'Letonia' => [56.9, 24.9], 'Liechtenstein' => [47.1, 9.5], 'Lituania' => [55.3, 23.9], 'Luxemburgo' => [49.8, 6.1],
        'Macedonia del Norte' => [41.6, 21.7, 'macedonia'], 'Malta' => [35.9, 14.4], 'Moldavia' => [47.2, 28.5, 'moldova'],
        'Mónaco' => [43.7, 7.4], 'Montenegro' => [42.8, 19.2], 'Noruega' => [64.5, 13.0],
        'Países Bajos' => [52.1, 5.3, 'holanda', 'paises bajos holanda'], 'Polonia' => [52.1, 19.4], 'Portugal' => [39.6, -8.0],
        'Reino Unido' => [54.1, -2.5, 'inglaterra', 'gran bretana', 'gran bretaña', 'escocia', 'gales', 'uk'],
        'República Checa' => [49.7, 15.3, 'chequia', 'rep checa'], 'Rumania' => [45.9, 25.0], 'Rusia' => [61.9, 96.7],
        'San Marino' => [43.9, 12.5], 'Serbia' => [44.2, 20.8], 'Suecia' => [62.8, 16.7], 'Suiza' => [46.8, 8.2],
        'Ucrania' => [49.0, 31.4], 'Vaticano' => [41.9, 12.5, 'ciudad del vaticano', 'santa sede'],
        // Asia
        'Afganistán' => [33.8, 66.0], 'Arabia Saudita' => [24.1, 44.5, 'arabia saudi', 'arabia'], 'Armenia' => [40.3, 44.9],
        'Azerbaiyán' => [40.3, 47.5, 'azerbaijan', 'azerbayan'], 'Bangladés' => [23.9, 90.2, 'bangladesh'], 'Baréin' => [26.0, 50.5, 'bahrein', 'bahrain'],
        'Brunéi' => [4.5, 114.7], 'Bután' => [27.4, 90.4, 'butan', 'bhutan'], 'Camboya' => [12.7, 104.9], 'Catar' => [25.3, 51.2, 'qatar'],
        'China' => [36.6, 103.8], 'Corea del Norte' => [40.2, 127.2], 'Corea del Sur' => [36.4, 127.8, 'corea'],
        'Emiratos Árabes Unidos' => [23.9, 54.3, 'emiratos arabes', 'emiratos', 'eau', 'dubai'], 'Filipinas' => [11.8, 122.9],
        'Georgia' => [42.2, 43.5], 'India' => [22.9, 79.6], 'Indonesia' => [-2.2, 117.3], 'Irak' => [33.0, 43.7, 'iraq'],
        'Irán' => [32.6, 54.3], 'Israel' => [31.5, 35.0], 'Japón' => [37.6, 138.0], 'Jordania' => [31.2, 36.8],
        'Kazajistán' => [48.2, 67.3, 'kazajstan', 'kazakhstan', 'kazakistan'], 'Kirguistán' => [41.5, 74.5, 'kirguizistan', 'kirguisia'],
        'Kuwait' => [29.3, 47.6], 'Laos' => [18.5, 103.7], 'Líbano' => [33.9, 35.9], 'Malasia' => [3.8, 109.7], 'Maldivas' => [3.7, 73.5],
        'Mongolia' => [46.8, 103.1], 'Myanmar' => [21.2, 96.5, 'birmania'], 'Nepal' => [28.2, 83.9], 'Omán' => [20.6, 56.1],
        'Pakistán' => [29.9, 69.3], 'Palestina' => [31.9, 35.2], 'Singapur' => [1.4, 103.8], 'Siria' => [35.0, 38.5],
        'Sri Lanka' => [7.6, 80.7], 'Tailandia' => [15.1, 101.0], 'Taiwán' => [23.7, 121.0], 'Tayikistán' => [38.5, 71.0],
        'Timor Oriental' => [-8.8, 125.8, 'timor', 'timor leste'], 'Turkmenistán' => [39.1, 59.4], 'Turquía' => [39.1, 35.2],
        'Uzbekistán' => [41.8, 63.1], 'Vietnam' => [16.6, 106.3], 'Yemen' => [15.9, 47.6],
        // África
        'Angola' => [-12.3, 17.5], 'Argelia' => [28.2, 2.6], 'Benín' => [9.6, 2.3], 'Botsuana' => [-22.2, 23.8, 'botswana'],
        'Burkina Faso' => [12.3, -1.8, 'burkina'], 'Burundi' => [-3.4, 29.9], 'Cabo Verde' => [15.1, -23.6], 'Camerún' => [5.7, 12.7],
        'Chad' => [15.4, 18.7], 'Comoras' => [-11.9, 43.7], 'Congo' => [-0.8, 15.2, 'republica del congo', 'congo brazzaville'],
        'Costa de Marfil' => [7.6, -5.6], 'Egipto' => [26.5, 29.9], 'Eritrea' => [15.4, 38.8], 'Esuatini' => [-26.6, 31.5, 'suazilandia', 'eswatini'],
        'Etiopía' => [8.6, 39.6], 'Gabón' => [-0.6, 11.8], 'Gambia' => [13.4, -15.4], 'Ghana' => [7.9, -1.2], 'Guinea' => [10.4, -10.9],
        'Guinea-Bisáu' => [12.0, -14.9, 'guinea bissau'], 'Guinea Ecuatorial' => [1.7, 10.3], 'Kenia' => [0.6, 37.8, 'kenya'],
        'Lesoto' => [-29.6, 28.2, 'lesotho'], 'Liberia' => [6.5, -9.3], 'Libia' => [27.0, 18.0], 'Madagascar' => [-19.4, 46.7],
        'Malaui' => [-13.2, 34.3, 'malawi'], 'Malí' => [17.3, -3.5], 'Marruecos' => [31.9, -6.3], 'Mauricio' => [-20.3, 57.6, 'isla mauricio', 'mauricius'],
        'Mauritania' => [20.3, -10.3], 'Mozambique' => [-17.3, 35.5], 'Namibia' => [-22.1, 17.2], 'Níger' => [17.4, 9.4], 'Nigeria' => [9.6, 8.1],
        'República Centroafricana' => [6.6, 20.5, 'centroafricana', 'centroafrica'],
        'República Democrática del Congo' => [-2.9, 23.6, 'congo kinshasa', 'rd congo', 'rdc', 'zaire'], 'Ruanda' => [-2.0, 29.9, 'rwanda'],
        'Santo Tomé y Príncipe' => [0.4, 6.7, 'santo tome'], 'Senegal' => [14.4, -14.5], 'Seychelles' => [-4.7, 55.5], 'Sierra Leona' => [8.6, -11.8],
        'Somalia' => [4.8, 45.7], 'Sudáfrica' => [-29.0, 25.1], 'Sudán' => [16.0, 29.9], 'Sudán del Sur' => [7.3, 30.2], 'Tanzania' => [-6.3, 34.8],
        'Togo' => [8.5, 1.0], 'Túnez' => [34.1, 9.6], 'Uganda' => [1.3, 32.4], 'Yibuti' => [11.7, 42.6, 'djibouti'], 'Zambia' => [-13.5, 27.8],
        'Zimbabue' => [-19.0, 29.9, 'zimbabwe'],
        // Oceanía
        'Australia' => [-25.7, 134.5], 'Fiyi' => [-17.8, 178.0, 'fiji'], 'Islas Marshall' => [7.1, 171.2, 'marshall'],
        'Islas Salomón' => [-9.6, 160.1, 'salomon'], 'Kiribati' => [1.4, 173.0], 'Micronesia' => [6.9, 158.2], 'Nauru' => [-0.5, 166.9],
        'Nueva Zelanda' => [-41.8, 172.8, 'nueva zelandia'], 'Palaos' => [7.5, 134.6, 'palau'], 'Papúa Nueva Guinea' => [-6.5, 145.2, 'papua', 'papua guinea'],
        'Samoa' => [-13.8, -172.1], 'Tonga' => [-21.2, -175.2], 'Tuvalu' => [-8.5, 179.2], 'Vanuatu' => [-16.2, 167.7],
    ];

    private const EARTH_RADIUS = 6371;

    /** @return string[] los nombres, por orden alfabético */
    public static function names(): array
    {
        $names = array_keys(self::ALL);
        usort($names, fn ($a, $b) => TextNormalizer::normalize($a) <=> TextNormalizer::normalize($b));

        return $names;
    }

    /**
     * El país que escribieron, o null si no se reconoce. Deja pasar errores de tipeo (1 letra desde 5, 2 desde 8), salvo
     * que quede igual de cerca de dos países.
     */
    public static function find(string $input): ?string
    {
        $in = self::key($input);
        if ($in === '') {
            return null;
        }

        $best = [];
        $bestDistance = PHP_INT_MAX;
        foreach (self::ALL as $name => $data) {
            foreach ([$name, ...array_slice($data, 2)] as $valid) {
                $valid = self::key($valid);
                if ($valid === $in) {
                    return $name;
                }
                $length = mb_strlen($valid);
                $allowed = $length >= 8 ? 2 : ($length >= 5 ? 1 : 0);
                if (abs($length - mb_strlen($in)) > $allowed) {
                    continue;
                }
                $distance = TextNormalizer::levenshtein($in, $valid);
                if ($distance <= $allowed && $distance <= $bestDistance) {
                    $best = $distance < $bestDistance ? [$name] : [...$best, $name];
                    $bestDistance = $distance;
                }
            }
        }
        $best = array_unique($best);

        return count($best) === 1 ? reset($best) : null;
    }

    /** Km de un centro al otro, redondeados a 100 (a 50 si están cerca). */
    public static function distance(string $from, string $to): int
    {
        [$lat1, $lon1, $lat2, $lon2] = self::radians($from, $to);
        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2;
        $km = 2 * self::EARTH_RADIUS * asin(min(1, sqrt($a)));
        $step = $km < 1000 ? 50 : 100;

        return max(50, (int) (round($km / $step) * $step));
    }

    /**
     * Para qué lado queda, como se ve en un mapa plano (rumbo constante). El camino más corto en el globo confundiría:
     * de la Argentina a Japón sale para el sur.
     */
    public static function arrow(string $from, string $to): string
    {
        [$lat1, $lon1, $lat2, $lon2] = self::radians($from, $to);
        $dLon = $lon2 - $lon1;
        if (abs($dLon) > M_PI) {
            $dLon -= 2 * M_PI * ($dLon <=> 0); // cruzando el Pacífico es más corto
        }
        $dLat = log(tan(M_PI / 4 + $lat2 / 2) / tan(M_PI / 4 + $lat1 / 2));
        $degrees = fmod(rad2deg(atan2($dLon, $dLat)) + 360, 360);

        return ['⬆️', '↗️', '➡️', '↘️', '⬇️', '↙️', '⬅️', '↖️'][(int) round($degrees / 45) % 8];
    }

    private static function radians(string $from, string $to): array
    {
        return array_map('deg2rad', [self::ALL[$from][0], self::ALL[$from][1], self::ALL[$to][0], self::ALL[$to][1]]);
    }

    /** Sin tildes ni lo que se escribe adelante: "¿Es la India?" → "india". */
    private static function key(string $text): string
    {
        return preg_replace('/^(?:(?:es|sera|creo que|el|la|las|los)\s+)+/', '', TextNormalizer::normalize($text));
    }
}
