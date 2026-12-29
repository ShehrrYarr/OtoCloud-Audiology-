{{--
    Caladea: the free font with Cambria's letter widths, used where Cambria isn't installed
    (the server that makes the PDFs, phones). See public/fonts/caladea/README.txt.
    PDFs get the files inline because headless Chrome has no web address to load them from.
--}}
<style>
@foreach (['Regular' => [400, 'normal'], 'Italic' => [400, 'italic'], 'Bold' => [700, 'normal'], 'BoldItalic' => [700, 'italic']] as $face => [$weight, $style])
    @php
        $file = "fonts/caladea/Caladea-{$face}.ttf";
        $url = $embed ? 'data:font/ttf;base64,'.base64_encode(file_get_contents(public_path($file))) : asset($file);
    @endphp
    @@font-face { font-family: Caladea; font-weight: {{ $weight }}; font-style: {{ $style }}; font-display: block; src: url("{{ $url }}") format("truetype"); }
@endforeach
</style>
