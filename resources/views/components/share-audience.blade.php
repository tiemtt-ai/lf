@props(['recipients' => [], 'scope' => 'private', 'userIds' => [], 'id' => 'share-audience', 'note' => null])
{{--
    Chia sẻ ba mức (ADR-0041 D1, D6), one look wherever a resource is shared: Chỉ mình tôi, Người được chọn (search and
    tick teachers), Cả trung tâm. Sends `share_scope` and `share_user_ids[]`; the ticked ids go as hidden inputs so a
    search that hides a ticked teacher does not drop them. `share-audience-set` (window event, detail {scope, ids}) resets
    it, for a page that opens one dialog for many rows; `exclude` (a user id) leaves out the owner of that row. An empty scope opens with no level chosen (bulk sharing).
    `share-audience-changed` (bubbles, detail {scope, count}) tells the form around it the level and how many teachers
    are ticked, so it can hold its submit until the choice is complete.
--}}
<div class="ui-share-audience"
     x-data="{
         scope: @js($scope ?: null),
         ids: @js(array_values(array_map('intval', $userIds))),
         search: '',
         everyone: @js(array_values($recipients)),
         exclude: null,
         get people() { return this.everyone.filter(person => person.id !== this.exclude); },
         get matches() {
             const text = this.search.trim().toLocaleLowerCase();
             return this.people.filter(person => (person.name + ' ' + person.email).toLocaleLowerCase().includes(text));
         },
     }"
     x-effect="$dispatch('share-audience-changed', { scope, count: ids.length })"
     @share-audience-set.window="scope = $event.detail.scope; exclude = $event.detail.exclude ?? null; ids = [...$event.detail.ids]; search = ''">
    <fieldset class="ui-field ui-field--full">
        <legend class="ui-field__label">{{ __('lf.LF_share_with') }}</legend>
        <div class="ui-framework-setup__choices ui-share-audience__levels">
            @foreach (['private', 'teachers', 'all_teachers'] as $level)
                <label class="ui-framework-setup__choice cursor-interaction">
                    <input type="radio" name="share_scope" value="{{ $level }}" x-model="scope">
                    <span>
                        <span class="ui-framework-setup__name">{{ __('lf.LF_share_level_'.$level) }}</span>
                        <span class="ui-caption">{{ __('lf.LF_share_level_'.$level.'_help') }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @if ($note)
            <p class="ui-caption">{{ $note }}</p>
        @endif
    </fieldset>
    {{-- Người được chọn (rà UI 2026-12-12): the count ticked sits beside the label; one teacher a line, the name and a
         short note of what they teach on the left, the email on the right. --}}
    <div class="ui-field ui-field--full ui-share__picker" x-show="scope === 'teachers'" x-cloak>
        <div class="ui-share__picker-head">
            <label class="ui-field__label" for="{{ $id }}-search">{{ __('lf.LF_share_pick') }}</label>
            <span class="ui-share__picked" aria-live="polite" x-text="@js(__('lf.LF_share_selected')) + ' ' + ids.length"></span>
        </div>
        <input id="{{ $id }}-search" type="search" x-model="search" placeholder="{{ __('lf.LF_share_search_placeholder') }}" autocomplete="off">
        <p class="ui-caption" x-show="people.length === 0">{{ __('lf.LF_share_no_teachers') }}</p>
        <p class="ui-caption" x-show="people.length > 0 && matches.length === 0">{{ __('lf.LF_share_no_match') }}</p>
        <div class="ui-share__people" x-show="matches.length > 0">
            <template x-for="person in matches" x-bind:key="person.id">
                <label class="ui-share__person ui-check cursor-interaction">
                    <input type="checkbox" x-bind:value="person.id" x-model.number="ids">
                    <span class="ui-share__name" x-text="person.name"></span>
                    <span class="ui-caption ui-share__note" x-show="person.note" x-text="person.note"></span>
                    <span class="ui-caption ui-share__email" x-text="person.email"></span>
                </label>
            </template>
        </div>
        <template x-if="scope === 'teachers'">
            <div>
                <template x-for="userId in ids" x-bind:key="userId">
                    <input type="hidden" name="share_user_ids[]" x-bind:value="userId">
                </template>
            </div>
        </template>
    </div>
</div>
