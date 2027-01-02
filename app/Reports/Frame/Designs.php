<?php

namespace App\Reports\Frame;

use App\Models\Lab;

/** The standard header and footer, and ready designs to start from. All are ordinary designs that can be changed on the canvas. */
final class Designs
{
    private const INK = '#1f2937';

    private const MUTED = '#6b7280';

    /** Width of the printed area, centred on the paper. */
    private const WIDTH = 190;

    private int $ids = 0;

    private float $left;

    private function __construct(private Lab $lab, private float $width)
    {
        $this->left = round(($width - self::WIDTH) / 2, 2);
    }

    /** What every lab prints until it saves a design of its own. */
    public static function standard(Lab $lab): array
    {
        return (new self($lab, Frame::paperWidth($lab)))->build('standard');
    }

    /** @return array<string, array{label: string, frame: array}> */
    public static function all(Lab $lab): array
    {
        $labels = ['standard' => 'Standard', 'centred' => 'Centred', 'bar' => 'Colour bar', 'two_logos' => 'Two logos', 'doctor' => 'Clinic and doctor', 'modern' => 'Modern', 'elegant' => 'Elegant'];

        return collect($labels)->map(fn ($label, $key) => ['label' => $label, 'frame' => (new self($lab, Frame::paperWidth($lab)))->build($key)])->all();
    }

    private function build(string $key): array
    {
        [$header, $footer] = match ($key) {
            'standard' => $this->standardDesign(),
            'centred' => $this->centred(),
            'bar' => $this->bar(),
            'two_logos' => $this->twoLogos(),
            'doctor' => $this->doctor(),
            'modern' => $this->modern(),
            'elegant' => $this->elegant(),
        };

        return ['w' => $this->width, 'header' => ['h' => $header[0], 'items' => $header[1]], 'footer' => ['h' => $footer[0], 'items' => $footer[1]]];
    }

    private function standardDesign(): array
    {
        $details = array_filter([
            $this->place() ? [$this->place()] : null,
            $this->contact() ? [$this->contact(), ['c' => self::MUTED]] : null,
        ]);

        return [
            [40.0, array_values(array_filter([
                $this->text($this->left, 10, 130, [['{clinic}', ['b' => true]]], 13.05, line: 1.15),
                $details ? $this->text($this->left, 16.1, 130, array_values($details), 9) : null,
                $this->picture('logo', $this->left + 140, 8, 50, 25),
                $this->line($this->left, 34, self::WIDTH, 0.4, '#9ca3af'),
            ]))],
            [49.0, [
                ...$this->signature($this->left + 130, 3, 60, 32),
                $this->text($this->left + 140, 39, 50, [['Page {page} of {pages}']], 7, self::MUTED, 'right'),
            ]],
        ];
    }

    private function centred(): array
    {
        $green = '#0f4c44';
        $x = $this->left;

        return [
            [46.0, [
                $this->picture('logo', $this->middle(40), 5, 40, 15),
                $this->text($x, 21, self::WIDTH, [['{clinic}', ['b' => true]]], 18, $green, 'center', line: 1.15),
                $this->text($x, 30.5, self::WIDTH, $this->details(), 9, self::INK, 'center'),
                $this->line($x, 41.5, self::WIDTH, 0.8, $green),
                $this->line($x, 42.8, self::WIDTH, 0.2, $green),
            ]],
            [46.0, [
                ...$this->signature($x + 130, 1, 60, 29),
                $this->line($x, 32.5, self::WIDTH, 0.4, $green),
                $this->text($x + 20, 35, 150, $this->details(), 8, self::MUTED, 'center'),
                $this->text($x + 150, 41, 40, [['Page {page} of {pages}']], 7, self::MUTED, 'right'),
            ]],
        ];
    }

    private function bar(): array
    {
        $blue = '#123c69';
        $x = $this->left;

        return [
            [43.0, [
                $this->box(0, 0, $this->width, 27, $blue, name: 'Background'),
                $this->box(0, 27, $this->width, 1.4, '#f05a28', name: 'Accent'),
                $this->text($x, 6.5, 130, [['{clinic}', ['b' => true]]], 20, '#ffffff', font: 'poppins', line: 1.1),
                $this->text($x, 16.5, 130, [['Hearing tests and hearing care']], 10, '#dbe7f3', font: 'poppins', line: 1.3),
                $this->box($x + 148, 3.5, 42, 20, '#ffffff', 2.5, 'Logo background'),
                $this->picture('logo', $x + 150, 4.5, 38, 18),
                ...$this->contacts($x, 32, $blue, 'poppins'),
            ]],
            [43.0, [
                ...$this->signature($x + 130, 1, 60, 29),
                $this->box(0, 33, $this->width, 10, $blue, name: 'Background'),
                $this->text($x, 36, 140, [[$this->contact() ?: '{clinic}']], 8.5, '#ffffff', font: 'poppins'),
                $this->text($x + 140, 36, 50, [['Page {page} of {pages}']], 8.5, '#ffffff', 'right', 'poppins'),
            ]],
        ];
    }

    private function twoLogos(): array
    {
        $x = $this->left;

        return [
            [41.0, [
                $this->picture('logo', $x, 6, 36, 27),
                $this->text($x + 40, 7, 110, [['{clinic}', ['b' => true]]], 17, '#7a1f2b', 'center', line: 1.15),
                $this->text($x + 40, 16, 110, [['Audiology and hearing aid clinic', ['b' => true]], ...$this->details()], 9, self::INK, 'center'),
                $this->picture(null, $x + 154, 6, 36, 27, 'Second logo'),
                $this->line($x, 36, self::WIDTH, 0.6, '#7a1f2b'),
            ]],
            [44.0, [
                ...$this->signature($x + 130, 1, 60, 29),
                $this->line($x, 33, self::WIDTH, 0.6, '#7a1f2b'),
                $this->text($x, 36, 140, [['Please bring this report with you to your next visit.']], 8, self::MUTED),
                $this->text($x + 140, 36, 50, [['Page {page} of {pages}']], 8, self::MUTED, 'right'),
            ]],
        ];
    }

    private function doctor(): array
    {
        $x = $this->left;
        $green = '#0f4c44';

        return [
            [44.0, [
                $this->text($x, 6, 78, [['{clinic}', ['b' => true, 's' => 14, 'c' => $green]], ['Pure tone audiometry'], ['Tympanometry'], ['Hearing aid fitting']], 9),
                $this->picture('logo', $this->middle(30), 7, 30, 26),
                $this->text($x + 112, 6, 78, [['{signatory}', ['b' => true, 's' => 14, 'c' => $green]], ['{signatory_title}'], ...$this->details()], 9, self::INK, 'right'),
                $this->line($x, 38, self::WIDTH, 0.7, $green),
            ]],
            [44.0, [
                ...$this->signature($x + 130, 1, 60, 29),
                $this->line($x, 33, self::WIDTH, 0.7, $green),
                ...$this->contacts($x, 36.5, $green),
                $this->text($x + 150, 37, 40, [['Page {page} of {pages}']], 7.5, self::MUTED, 'right'),
            ]],
        ];
    }

    private function modern(): array
    {
        $x = $this->left;
        $teal = '#0e7c7b';

        return [
            [40.0, [
                $this->box(0, 0, 6, 34, $teal, name: 'Side bar'),
                $this->text($x + 2, 8, 120, [['{clinic}', ['b' => true]]], 19, $teal, font: 'montserrat', line: 1.1),
                $this->text($x + 2, 17.5, 120, $this->details(), 9, self::MUTED, font: 'montserrat', line: 1.4),
                $this->picture('logo', $x + 145, 6, 45, 24),
                $this->line($x + 2, 35.5, 188, 0.3, '#cbd5e1'),
            ]],
            [42.0, [
                ...$this->signature($x + 130, 1, 60, 29),
                $this->box(0, 32.5, $this->width, 9.5, '#e6f4f3', name: 'Background'),
                ...$this->contacts($x + 2, 35, $teal, 'montserrat'),
                $this->text($x + 150, 35.4, 40, [['Page {page} of {pages}']], 8, $teal, 'right', 'montserrat'),
            ]],
        ];
    }

    private function elegant(): array
    {
        $x = $this->left;
        $gold = '#9a7b2f';

        return [
            [43.0, [
                $this->picture('logo', $x, 7, 34, 26),
                $this->text($x + 38, 9, 152, [['{clinic}', ['b' => true]]], 22, '#1c2536', font: 'playfair', line: 1.1),
                $this->line($x + 38, 20.5, 30, 0.6, $gold),
                $this->text($x + 38, 23.5, 152, $this->details(), 9.5, self::INK),
                $this->line($x, 37.5, self::WIDTH, 0.3, $gold),
            ]],
            [44.0, [
                ...$this->signature($x + 130, 1, 60, 29),
                $this->line($x, 33, self::WIDTH, 0.3, $gold),
                $this->text($x, 36, 140, [['Thank you for your trust.', ['i' => true]]], 10, $gold, font: 'playfair'),
                $this->text($x + 140, 36.5, 50, [['Page {page} of {pages}']], 8, self::MUTED, 'right'),
            ]],
        ];
    }

    /* ---- parts ---- */

    private function middle(float $w): float
    {
        return round(($this->width - $w) / 2, 2);
    }

    private function place(): string
    {
        return implode(', ', array_filter([$this->lab->address ? '{address}' : null, $this->lab->city ? '{city}' : null]));
    }

    private function contact(): string
    {
        return implode(' · ', array_filter([$this->lab->phone ? 'Tel: {phone}' : null, $this->lab->email ? '{email}' : null]));
    }

    /** Address and contact, one line each. */
    private function details(): array
    {
        return array_map(fn ($line) => [$line], array_values(array_filter([$this->place(), $this->contact()]))) ?: [['{address}'], ['Tel: {phone}']];
    }

    /** Phone, email and address in a row, each with its symbol. */
    private function contacts(float $x, float $y, string $color, string $font = 'cambria'): array
    {
        $items = [];
        foreach ([['phone', 'phone', 30], ['mail', 'email', 50], ['pin', 'city', 30]] as [$icon, $field, $w]) {
            if (! $this->lab->{$field}) {
                continue;
            }
            $items[] = ['id' => $this->id(), 'type' => 'icon', 'x' => $x, 'y' => $y, 'w' => 4, 'h' => 4, 'icon' => $icon, 'color' => $color];
            $items[] = $this->text($x + 5.5, $y, $w, [['{'.$field.'}']], 9, self::INK, font: $font);
            $x += $w + 8;
        }

        return $items;
    }

    /** Signature and stamp above a line with the name, as wide and high as given. */
    private function signature(float $x, float $y, float $w, float $h): array
    {
        $words = 8.2;
        $room = $h - $words;
        $both = $this->lab->signature_path && $this->lab->setting('reports.stamp_path');
        $pictures = match (true) {
            $both => [$this->picture('signature', $x, $y, $w * 0.55, $room), $this->picture('stamp', $x + $w * 0.58, $y, $w * 0.42, $room)],
            (bool) $this->lab->setting('reports.stamp_path') => [$this->picture('stamp', $x + $w * 0.275, $y, $w * 0.45, $room)],
            default => [$this->picture('signature', $x + $w * 0.2, $y, $w * 0.6, $room)],
        };

        return [
            ...$pictures,
            $this->line($x, $y + $room - 1, $w, 0.3, self::MUTED),
            $this->text($x, $y + $room + 0.75, $w, [['{signatory}', ['b' => true]], [$this->lab->setting('reports.signatory_title') ? 'Audiologist · {signatory_title}' : 'Audiologist', ['c' => self::MUTED]]], 8, self::INK, 'center'),
        ];
    }

    private function id(): string
    {
        return 's'.(++$this->ids);
    }

    /** @param  list<array{0: string, 1?: array}>  $lines */
    private function text(float $x, float $y, float $w, array $lines, float $size, string $color = self::INK, string $align = 'left', string $font = 'cambria', float $line = 1.25): array
    {
        $height = array_sum(array_map(fn ($l) => ($l[1]['s'] ?? $size) * $line * 25.4 / 72, $lines));

        return ['id' => $this->id(), 'type' => 'text', 'x' => round($x, 2), 'y' => $y, 'w' => $w, 'h' => round($height, 2), 'font' => $font, 'size' => $size, 'color' => $color, 'line' => $line,
            'paras' => array_map(fn ($l) => ['align' => $align, 'runs' => [['t' => $l[0], ...($l[1] ?? [])]]], $lines)];
    }

    private function picture(?string $src, float $x, float $y, float $w, float $h, ?string $name = null): array
    {
        return ['id' => $this->id(), 'type' => 'image', 'x' => round($x, 2), 'y' => $y, 'w' => round($w, 2), 'h' => round($h, 2), ...($name ? ['name' => $name] : []),
            'src' => $src, 'crop' => [0, 0, 0, 0], 'radius' => 0, 'flip' => false];
    }

    private function line(float $x, float $y, float $w, float $thickness, string $color): array
    {
        // Two millimetres high, so that it is easy to grab; the line runs through the middle.
        return ['id' => $this->id(), 'type' => 'line', 'x' => round($x, 2), 'y' => $y, 'w' => $w, 'h' => 2, 'color' => $color, 'sw' => $thickness, 'dash' => 'solid'];
    }

    private function box(float $x, float $y, float $w, float $h, string $fill, float $radius = 0, ?string $name = null): array
    {
        return ['id' => $this->id(), 'type' => 'rect', 'x' => round($x, 2), 'y' => $y, 'w' => $w, 'h' => $h, ...($name ? ['name' => $name] : []),
            'fill' => $fill, 'stroke' => null, 'sw' => 0.4, 'dash' => 'solid', 'radius' => $radius];
    }
}
