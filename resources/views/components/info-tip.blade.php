{{-- Accessible help bubble: an "i" button that shows the text on hover, keyboard focus or tap.
     The text is also the button's description, so screen readers read it without opening.
     `expr` is an Alpine expression for text that follows the form (the server renders `text` first).
     `align` is the side the bubble prefers. When shown, the bubble is placed against the window (position: fixed),
     so a popup's scrolling body neither cuts it off nor grows a scrollbar for it; it moves to the side or above
     when there is no room, keeping inside the popup (Owner 2026-12-03). `suffix` is an Alpine expression that makes the
     bubble's id unique when the tip sits in an x-for row (rà Kiểm tra 2026-12-05). With room on neither side, the
     bubble takes the roomier one and scrolls inside, so a low window never cuts it off (rà Kiểm tra 2026-12-09). --}}
@props(['text', 'label' => null, 'align' => 'start', 'expr' => null, 'suffix' => null])
@php($tipId = 'lf-info-tip-'.\Illuminate\Support\Str::random(8))
<span {{ $attributes->merge(['class' => 'lf-info-tip lf-info-tip--'.$align]) }}
      x-data="{ open: false, place() {
          const bubble = this.$refs.bubble;
          if (getComputedStyle(bubble).display === 'none') return;
          const button = this.$refs.button.getBoundingClientRect(), gap = 8, edge = 8;
          Object.assign(bubble.style, { position: 'fixed', top: '0px', left: '0px', right: 'auto', bottom: 'auto', maxHeight: '', overflowY: '' });
          const box = bubble.getBoundingClientRect();
          {{-- A transformed popup makes itself the box of a fixed element: box.left/top is then its corner, not 0. --}}
          const originX = box.left, originY = box.top;
          const frame = this.$el.closest('.ui-modal, .lf-modal-card')?.getBoundingClientRect() ?? { left: 0, top: 0, right: window.innerWidth, bottom: window.innerHeight };
          let left = @js($align) === 'end' ? button.right - box.width : button.left;
          left = Math.max(frame.left + edge, Math.min(left, frame.right - box.width - edge));
          let top = button.bottom + gap;
          const below = frame.bottom - edge - top, above = button.top - gap - (frame.top + edge);
          if (box.height > below) {
              if (box.height <= above) top = button.top - gap - box.height;
              else {
                  {{-- Room on neither side (a low window): the roomier side, scrolling inside (rà Kiểm tra 2026-12-09). --}}
                  const room = Math.max(above, below);
                  Object.assign(bubble.style, { maxHeight: room + 'px', overflowY: 'auto' });
                  if (above > below) top = frame.top + edge;
              }
          }
          Object.assign(bubble.style, { top: (top - originY) + 'px', left: (left - originX) + 'px' });
      } }"
      :class="{ 'is-open': open }"
      x-on:mouseenter="place()" x-on:focusin="place()"
      x-on:scroll.window.capture.passive="place()" x-on:resize.window="place()"
      x-on:click.outside="open = false"
      x-on:keydown.escape="open = false">
    <button type="button" class="lf-info-tip__button" x-ref="button"
            aria-label="{{ $label ?? __('lf.LF_common_info_tip_label') }}"
            @if ($suffix) x-bind:aria-describedby="'{{ $tipId }}-' + ({{ $suffix }})" @else aria-describedby="{{ $tipId }}" @endif
            x-bind:aria-expanded="open.toString()"
            x-on:click.prevent="open = ! open; $nextTick(() => place())">i</button>
    <span @if ($suffix) x-bind:id="'{{ $tipId }}-' + ({{ $suffix }})" @else id="{{ $tipId }}" @endif role="tooltip" class="lf-info-tip__bubble" x-ref="bubble" @if ($expr) x-text="{{ $expr }}" @endif>{{ $text }}</span>
</span>
