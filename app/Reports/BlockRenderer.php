<?php

namespace App\Reports;

/** Turns layout blocks into HTML; the same output is used by the designer, print preview and PDF. */
final class BlockRenderer
{
    public function render(array $block, ReportContext $ctx): string
    {
        $definition = BlockCatalog::get($block['type']);
        $view = ($definition['module'] ?? false) ? 'reports.blocks.module' : 'reports.blocks.'.str_replace('_', '-', $block['type']);

        return view($view, [
            'block' => $block,
            'o' => BlockCatalog::options($block['type'], $block['options'] ?? []),
            'ctx' => $ctx,
            'definition' => $definition,
        ])->render();
    }

    /** Positioned blocks of one page. */
    public function page(array $page, ReportContext $ctx): string
    {
        $html = '';

        foreach ($page['blocks'] ?? [] as $block) {
            $inner = trim($this->render($block, $ctx));
            if ($inner === '' && ! $ctx->design) {
                continue;
            }

            $style = sprintf('left:%smm;top:%smm;width:%smm;height:%smm;', $block['x'], $block['y'], $block['w'], $block['h']);
            $border = ($block['options']['border'] ?? false) ? ' has-border' : '';
            $html .= '<div class="oto-rb oto-rb-'.e($block['type']).$border.'" style="'.$style.'">'.$inner.'</div>';
        }

        return $html;
    }
}
