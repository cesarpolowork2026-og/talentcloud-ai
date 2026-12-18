{{-- Nombre de archivo largo sin espacios («CV_Marco_Diaz_Asistente_de_Logistica.docx»): ofrece puntos de corte
     tras «_» y «-» y antes de la extensión, para que en móvil no se parta a mitad de una palabra («….doc / x»). --}}
@props(['nombre'])
@foreach (preg_split('/(?<=[_-])|(?=\.[^.]+$)/', (string) $nombre) as $parte){{ $parte }}<wbr>@endforeach
