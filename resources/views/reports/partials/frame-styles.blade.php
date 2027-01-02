{{-- The designed header and footer: the same rules on paper, in the PDF and on the canvas. --}}
<style>
    .oto-frame { position: absolute; left: 0; right: 0; overflow: hidden; }
    .oto-frame.is-header { top: 0; }
    .oto-frame.is-footer { bottom: 0; }
    /* contain: an item is never split over two pages. Its words are laid out four times larger, so near the
       bottom of the paper the PDF would otherwise push their second line to a next page, where it is lost. */
    .fr-item { position: absolute; box-sizing: border-box; transform-origin: 50% 50%; contain: size; }
    .fr-item *, .fr-item *::before { box-sizing: border-box; }
    .fr-item > svg { display: block; width: 100%; height: 100%; }
    /* Four times larger and scaled down: letter widths are then the same on the screen, on paper and in the PDF. */
    .fr-words { width: 400%; transform: scale(0.25); transform-origin: 0 0; white-space: pre-wrap; overflow-wrap: anywhere; font-weight: 400; font-style: normal; text-align: left; font-variant-ligatures: none; }
    .fr-words p { margin: 0; padding: 0; }
    .fr-picture { position: relative; width: 100%; height: 100%; overflow: hidden; }
    .fr-picture img { position: absolute; display: block; max-width: none; max-height: none; }
    .fr-shape { width: 100%; height: 100%; }
    .fr-line { position: absolute; left: 0; right: 0; top: 50%; transform: translateY(-50%); }
</style>
