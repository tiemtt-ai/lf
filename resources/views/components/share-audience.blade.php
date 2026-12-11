@props(['recipients' => [], 'scope' => 'private', 'userIds' => [], 'id' => 'share-audience', 'note' => null])
{{--
    Chia sẻ ba mức (ADR-0041 D1, D6), one look wherever a resource is shared: Chỉ mình tôi, Người được chọn (search and
    tick teachers), Cả trung tâm. Sends `share_scope` and `share_user_ids[]`; the ticked ids go as hidden inputs so a
    search that hides a ticked teacher does not drop them. `share-audience-set` (window event, detail {scope, ids}) resets
    it, for a page that opens one dialog for many rows.
--}}
<div class="ui-share-audience"
     x-data="{
         scope: @js($scope),
         ids: @js(array_values(array_map('intval', $userIds))),
         search: '',
         people: @js(array_values($recipients)),
         get matches() {
             const text = this.search.trim().toLocaleLowerCase();
             return this.people.filter(person => (person.name + ' ' + person.email).toLocaleLowerCase().includes(text));
         },
     }"
     @share-audience-set.window="scope = $event.detail.scope; ids = [...$event.detail.ids]; search = ''">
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
    <div class="ui-field ui-field--full" x-show="scope === 'teachers'" x-cloak>
        <label class="ui-field__label" for="{{ $id }}-search">{{ __('lf.LF_share_pick') }}</label>
        <input id="{{ $id }}-search" type="search" x-model="search" placeholder="{{ __('lf.LF_share_search_placeholder') }}" autocomplete="off">
        <p class="ui-caption" x-show="people.length === 0">{{ __('lf.LF_share_no_teachers') }}</p>
        <div class="ui-share__people">
            <template x-for="person in matches" x-bind:key="person.id">
                <label class="ui-share__person ui-check cursor-interaction">
                    <input type="checkbox" x-bind:value="person.id" x-model.number="ids">
                    <span class="ui-share__copy"><span x-text="person.name"></span><span class="ui-caption" x-text="person.email"></span></span>
                </label>
            </template>
        </div>
        <p class="ui-caption" aria-live="polite" x-text="@js(__('lf.LF_share_selected')) + ' ' + ids.length"></p>
        <template x-if="scope === 'teachers'">
            <div>
                <template x-for="userId in ids" x-bind:key="userId">
                    <input type="hidden" name="share_user_ids[]" x-bind:value="userId">
                </template>
            </div>
        </template>
    </div>
</div>
