@php
    $livewire = $livewire ?? false;
    $scrollTo = $scrollTo ?? 'body';
    $numbered = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $pageName = $paginator->getPageName();
    $current = $paginator->currentPage();
    $control = 'inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg border border-zinc-200 bg-transparent px-2 text-sm font-medium text-zinc-700 transition-colors enabled:hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-default disabled:opacity-45 dark:border-white/15 dark:text-zinc-200 dark:enabled:hover:bg-white/10';
    $active = 'inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg bg-accent px-2 text-sm font-semibold text-accent-foreground';
@endphp

@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pagination controls') }}" class="flex flex-wrap items-center justify-between gap-3 py-2" data-pagination="{{ $pageName }}">
        @if ($paginator->firstItem() !== null)
            <span class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ $numbered
                    ? __('Showing :first–:last of :total', ['first' => $paginator->firstItem(), 'last' => $paginator->lastItem(), 'total' => $paginator->total()])
                    : __('Showing :first–:last', ['first' => $paginator->firstItem(), 'last' => $paginator->lastItem()]) }}
            </span>
        @endif

        <div class="flex min-w-0 flex-wrap items-center gap-2">
            @foreach ([
                ['label' => 'pagination.previous', 'icon' => 'chevron-left', 'url' => $paginator->previousPageUrl(), 'action' => 'previousPage'],
                ['label' => 'pagination.next', 'icon' => 'chevron-right', 'url' => $paginator->nextPageUrl(), 'action' => 'nextPage'],
            ] as $step)
                @if ($step['url'] === null)
                    <button type="button" disabled aria-label="{{ __($step['label']) }}" class="{{ $control }}">
                        <flux:icon :name="$step['icon']" variant="micro" class="rtl:rotate-180" aria-hidden="true" />
                    </button>
                @elseif ($livewire)
                    <button type="button" wire:click="{{ $step['action'] }}(@js($pageName))"
                        @if ($scrollTo !== false) x-on:click="($el.closest(@js($scrollTo)) ?? document.querySelector(@js($scrollTo)))?.scrollIntoView()" @endif
                        aria-label="{{ __($step['label']) }}" class="{{ $control }}">
                        <flux:icon :name="$step['icon']" variant="micro" class="rtl:rotate-180" aria-hidden="true" />
                    </button>
                @else
                    <a href="{{ $step['url'] }}" rel="{{ $loop->first ? 'prev' : 'next' }}" aria-label="{{ __($step['label']) }}" class="{{ $control }} hover:bg-zinc-100 dark:hover:bg-white/10">
                        <flux:icon :name="$step['icon']" variant="micro" class="rtl:rotate-180" aria-hidden="true" />
                    </a>
                @endif

                @if ($loop->first)
                    <span aria-current="page" aria-label="{{ __('Page :page', ['page' => $current]) }}" @class([$active, 'sm:hidden' => $numbered])>{{ $current }}</span>

                    @if ($numbered)
                        <div class="hidden flex-wrap items-center gap-2 sm:flex">
                            @foreach ($elements as $element)
                                @if (is_string($element))
                                    <span class="px-1 text-zinc-600 dark:text-zinc-400" aria-hidden="true">{{ $element }}</span>
                                @else
                                    @foreach ($element as $page => $url)
                                        @if ($page === $current)
                                            <span aria-current="page" aria-label="{{ __('Page :page', ['page' => $page]) }}" class="{{ $active }}" wire:key="pagination-{{ $pageName }}-{{ $page }}">{{ $page }}</span>
                                        @elseif ($livewire)
                                            <button type="button" wire:key="pagination-{{ $pageName }}-{{ $page }}" wire:click="gotoPage({{ $page }}, @js($pageName))"
                                                @if ($scrollTo !== false) x-on:click="($el.closest(@js($scrollTo)) ?? document.querySelector(@js($scrollTo)))?.scrollIntoView()" @endif
                                                aria-label="{{ __('Page :page', ['page' => $page]) }}" class="{{ $control }}">{{ $page }}</button>
                                        @else
                                            <a href="{{ $url }}" aria-label="{{ __('Page :page', ['page' => $page]) }}" class="{{ $control }} hover:bg-zinc-100 dark:hover:bg-white/10">{{ $page }}</a>
                                        @endif
                                    @endforeach
                                @endif
                            @endforeach
                        </div>
                    @endif
                @endif
            @endforeach
        </div>
    </nav>
@endif
