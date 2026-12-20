{{-- Herozi sidebar markup; wire:current marks the active link after every navigation. --}}
<ul class="main-menu" role="menu">
    @foreach (\App\Support\Navigation::for(auth()->user()) as $section)
        <li class="menu-title" role="presentation" wire:key="menu-title-{{ $loop->index }}">{{ $section['title'] }}</li>
        @foreach ($section['items'] as $item)
            <li class="slide" wire:key="menu-{{ $item['route'] }}">
                <a href="{{ route($item['route']) }}" class="side-menu__item" role="menuitem"
                   wire:navigate
                   @if (str_ends_with($item['route'], 'dashboard')) wire:current.exact="active" @else wire:current="active" @endif>
                    <span class="side_menu_icon"><i class="{{ $item['icon'] }}"></i></span>
                    <span class="side-menu__label">{{ $item['label'] }}</span>
                </a>
            </li>
        @endforeach
    @endforeach
</ul>
