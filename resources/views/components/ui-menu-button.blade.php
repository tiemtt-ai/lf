{{-- UI Kit menu button (Owner decision 2026-12-12, first use: Nhập / Xuất Excel of the question list): one outline button that
     opens a short list of related actions, so a list toolbar holds one button instead of several. Disclosure pattern: the
     button says whether the list is open (aria-expanded); click, Enter or ↓ opens it, Esc closes it and gives the focus back,
     a click outside closes it, ↑/↓ move between the entries. Entries are links or buttons with `ui-menu-button__item`
     (an entry that needs an ⓘ beside it sits in a `ui-menu-button__row`); choosing one closes the list. The list opens under
     the button and turns to the right edge when there is no room on the right. --}}
@props(['label', 'icon' => null])
@php($panelId = 'ui-menu-'.\Illuminate\Support\Str::random(8))
<div {{ $attributes->class('ui-menu-button') }}
     x-data="{
         open: false,
         items() { return [...this.$refs.panel.querySelectorAll('.ui-menu-button__item')]; },
         show(focusIndex = null) {
             this.open = true;
             // After x-show has drawn the list (a $nextTick can come before it), so it can be measured and focused.
             setTimeout(() => {
                 const panel = this.$refs.panel;
                 panel.removeAttribute('data-align');
                 if (panel.getBoundingClientRect().right > window.innerWidth - 8) panel.setAttribute('data-align', 'end');
                 if (focusIndex !== null) this.items().at(focusIndex)?.focus();
             }, 0);
         },
         hide(returnFocus = false) {
             if (!this.open) return;
             this.open = false;
             if (returnFocus) this.$refs.trigger.focus();
         },
         move(step) {
             const list = this.items();
             const index = list.indexOf(document.activeElement);
             list.at((index + step + list.length) % list.length)?.focus();
         },
     }"
     x-on:keydown.escape="if (open) { $event.stopPropagation(); hide(true); }"
     x-on:click.outside="hide()"
     x-on:focusout="if (open && $event.relatedTarget && ! $el.contains($event.relatedTarget)) hide()">
    <button type="button" class="ui-button ui-button--outline cursor-interaction" x-ref="trigger"
            aria-haspopup="true" aria-expanded="false" :aria-expanded="open.toString()" aria-controls="{{ $panelId }}"
            x-on:click="open ? hide() : show()" x-on:keydown.down.prevent="show(0)">
        @if ($icon)
            <x-backend-icon :name="$icon" class="ui-icon" />
        @endif
        {{ $label }}
        <x-backend-icon name="chevron-down" class="ui-icon ui-menu-button__chevron" />
    </button>
    <div id="{{ $panelId }}" class="ui-menu-button__panel" x-ref="panel" x-cloak x-show="open"
         x-on:click="if ($event.target.closest('.ui-menu-button__item')) hide()"
         x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)">
        {{ $slot }}
    </div>
</div>
