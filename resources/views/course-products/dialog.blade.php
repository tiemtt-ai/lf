@php
    $isEdit = isset($product) && $product !== null;
    $archived = $isEdit && $product->status === 'archived';
@endphp
<form class="ui-modal__form" data-modal-columns="2" method="POST" enctype="multipart/form-data" novalidate
      action="{{ $isEdit ? route($routePrefix.'.update', array_filter(['id' => $product->id, 'context' => request()->query('context') === 'workspace' ? 'workspace' : null])) : route($routePrefix.'.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        {{-- What this form shows: a status left as it was follows the stored one when someone else changed it meanwhile. --}}
        <input type="hidden" name="loaded_status" value="{{ $product->status }}">
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="product-dialog-title">
                {{ $isEdit ? __('lf.LF_course_product_common_edit') : __('lf.LF_course_product_common_create') }}
            </h3>
            {{-- The code is system-assigned and read-only, so it identifies the Product here instead of taking a field. --}}
            @if ($isEdit)
                <span class="ui-caption" data-product-code>{{ __('lf.LF_course_product_common_product_code') }}: {{ $product->product_code }}</span>
            @endif
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        @include('course-products.partials.dialog-fields')
    </div>
    <x-ui-upload-progress />
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>
            {{ __('lf.LF_common_button_cancel') }}
        </button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit @disabled($archived)>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
