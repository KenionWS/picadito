@php($map = ['draft' => ['Borrador', 'gray'], 'approved' => ['Aprobado', 'green'], 'scheduled' => ['Asignado', 'yellow'], 'used' => ['Usado', 'orange'], 'archived' => ['Archivado', 'gray']])
@php([$label, $color] = $map[$status] ?? [$status, 'gray'])
<span class="badge {{ $color }}">{{ $label }}</span>
