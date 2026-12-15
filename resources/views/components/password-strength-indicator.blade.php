@once
    <style>
        .fpp-pwd-strength {
            width: 100%;
            box-sizing: border-box;
            margin-top: 0.4rem;
            padding: 0.75rem 0.9rem;
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            background-color: #f9fafb;
            display: grid;
            gap: 0.6rem;
            transition: border-color 0.2s ease, background-color 0.2s ease;
        }
        .dark .fpp-pwd-strength {
            border-color: rgba(255, 255, 255, 0.12);
            background-color: rgba(255, 255, 255, 0.03);
        }
        .fpp-pwd-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }
        .fpp-pwd-title {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: #374151;
        }
        .dark .fpp-pwd-title {
            color: #e5e7eb;
        }
        .fpp-pwd-title-icon {
            width: 0.95rem;
            height: 0.95rem;
            color: #9ca3af;
            flex-shrink: 0;
        }
        .fpp-pwd-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.15rem 0.6rem;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 700;
            line-height: 1.25;
            border: 1px solid transparent;
            transition: all 0.2s ease;
        }
        .fpp-pwd-badge.is-empty {
            background-color: #f3f4f6;
            color: #4b5563;
            border-color: #e5e7eb;
        }
        .dark .fpp-pwd-badge.is-empty {
            background-color: #1f2937;
            color: #d1d5db;
            border-color: #374151;
        }
        .fpp-pwd-badge.is-weak {
            background-color: #fef2f2;
            color: #b91c1c;
            border-color: #fecaca;
        }
        .dark .fpp-pwd-badge.is-weak {
            background-color: rgba(239, 68, 68, 0.15);
            color: #f87171;
            border-color: rgba(239, 68, 68, 0.35);
        }
        .fpp-pwd-badge.is-medium {
            background-color: #fffbeb;
            color: #b45309;
            border-color: #fde68a;
        }
        .dark .fpp-pwd-badge.is-medium {
            background-color: rgba(245, 158, 11, 0.15);
            color: #fbbf24;
            border-color: rgba(245, 158, 11, 0.35);
        }
        .fpp-pwd-badge.is-strong {
            background-color: #f0f9ff;
            color: #0369a1;
            border-color: #bae6fd;
        }
        .dark .fpp-pwd-badge.is-strong {
            background-color: rgba(14, 165, 233, 0.15);
            color: #38bdf8;
            border-color: rgba(14, 165, 233, 0.35);
        }
        .fpp-pwd-badge.is-very-strong {
            background-color: #ecfdf5;
            color: #047857;
            border-color: #a7f3d0;
        }
        .dark .fpp-pwd-badge.is-very-strong {
            background-color: rgba(16, 185, 129, 0.15);
            color: #34d399;
            border-color: rgba(16, 185, 129, 0.35);
        }
        .fpp-pwd-bars {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.35rem;
        }
        .fpp-pwd-bar {
            height: 0.375rem;
            border-radius: 9999px;
            background-color: #e5e7eb;
            transition: background-color 0.25s ease;
        }
        .dark .fpp-pwd-bar {
            background-color: #374151;
        }
        .fpp-pwd-bar.is-weak { background-color: #ef4444; }
        .fpp-pwd-bar.is-medium { background-color: #f59e0b; }
        .fpp-pwd-bar.is-strong { background-color: #0ea5e9; }
        .fpp-pwd-bar.is-very-strong { background-color: #10b981; }
        .fpp-pwd-rules {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 0.35rem 0.75rem;
        }
        .fpp-pwd-rules.is-multi {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        @media (max-width: 640px) {
            .fpp-pwd-rules.is-multi {
                grid-template-columns: minmax(0, 1fr);
            }
        }
        .fpp-pwd-rule {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.76rem;
            line-height: 1.35;
            color: #6b7280;
            transition: color 0.2s ease;
        }
        .dark .fpp-pwd-rule {
            color: #9ca3af;
        }
        .fpp-pwd-rule.is-met {
            color: #047857;
            font-weight: 500;
        }
        .dark .fpp-pwd-rule.is-met {
            color: #34d399;
        }
        .fpp-pwd-rule-icon {
            width: 0.95rem;
            height: 0.95rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            color: #9ca3af;
            transition: color 0.2s ease;
        }
        .fpp-pwd-rule.is-met .fpp-pwd-rule-icon {
            color: #059669;
        }
        .dark .fpp-pwd-rule.is-met .fpp-pwd-rule-icon {
            color: #34d399;
        }
        .fpp-pwd-rule-icon svg {
            width: 0.95rem;
            height: 0.95rem;
        }
    </style>
@endonce

@php
    $field = $passwordField ?? 'password';
    $minLen = (int) ($minLength ?? 8);
    $strong = (bool) ($requireStrong ?? false);
    $initial = (string) ($currentValue ?? '');
    $labels = [
        'empty' => __('filament-password-policy::password-policy.strength.levels.empty'),
        'weak' => __('filament-password-policy::password-policy.strength.levels.weak'),
        'medium' => __('filament-password-policy::password-policy.strength.levels.medium'),
        'strong' => __('filament-password-policy::password-policy.strength.levels.strong'),
        'very_strong' => __('filament-password-policy::password-policy.strength.levels.very_strong'),
    ];
@endphp

<div
    x-data="{
        field: @js($field),
        value: @js($initial),
        minLength: @js($minLen),
        requireStrong: @js($strong),
        labels: @js($labels),
        boundInput: null,
        findInput() {
            const fieldWrapper = this.$el.closest('.fi-fo-field, [data-field-wrapper]');
            const scope = fieldWrapper || this.$el.closest('form') || document;
            return scope.querySelector('[data-fpp-field=&quot;' + this.field + '&quot;]');
        },
        syncFromInput() {
            const input = this.boundInput || this.findInput();
            if (input && typeof input.value === 'string') {
                this.value = input.value;
            }
        },
        init() {
            const bindInput = () => {
                const input = this.findInput();
                if (! input) {
                    return;
                }
                this.boundInput = input;

                if (typeof input.value === 'string' && input.value !== this.value) {
                    this.value = input.value;
                }

                if (! input.dataset.fppStrengthBound) {
                    input.dataset.fppStrengthBound = '1';
                    const onInputChange = () => {
                        this.value = input.value || '';
                    };
                    input.addEventListener('input', onInputChange);
                    input.addEventListener('change', onInputChange);

                    const wireModelAttr = Array.from(input.attributes).find((attr) => attr.name.startsWith('wire:model'));
                    if (wireModelAttr && wireModelAttr.value && this.$wire && typeof this.$wire.$watch === 'function') {
                        this.$wire.$watch(wireModelAttr.value, (val) => {
                            this.value = typeof val === 'string' ? val : (input.value || '');
                        });
                    }
                }
            };

            this.$nextTick(bindInput);

            if (window.Livewire && typeof window.Livewire.hook === 'function') {
                window.Livewire.hook('commit', ({ succeed }) => {
                    succeed(() => {
                        if (! document.body.contains(this.$el)) {
                            return;
                        }
                        this.$nextTick(() => {
                            bindInput();
                            this.syncFromInput();
                        });
                    });
                });
            }
        },
        syncFromServer(newVal) {
            if (typeof newVal === 'string') {
                this.value = newVal;
            }
        },
        get hasMinLength() {
            return this.value.length >= this.minLength;
        },
        get hasUpper() {
            return /[A-Z]/.test(this.value);
        },
        get hasLower() {
            return /[a-z]/.test(this.value);
        },
        get hasNumber() {
            return /[0-9]/.test(this.value);
        },
        get hasSymbol() {
            return /[^A-Za-z0-9\s]/.test(this.value);
        },
        get score() {
            if (! this.value) {
                return 0;
            }
            let s = 0;
            if (this.hasMinLength) s++;
            if (this.hasUpper && this.hasLower) s++;
            if (this.hasNumber) s++;
            if (this.hasSymbol) s++;
            if (this.value.length >= Math.max(12, this.minLength + 4) && s >= 3) {
                s = Math.min(4, s + 1);
            }
            return Math.max(1, Math.min(4, s));
        },
        get levelClass() {
            if (this.score === 0) return 'is-empty';
            if (this.score === 1) return 'is-weak';
            if (this.score === 2) return 'is-medium';
            if (this.score === 3) return 'is-strong';
            return 'is-very-strong';
        },
        get levelLabel() {
            if (this.score === 0) return this.labels.empty;
            if (this.score === 1) return this.labels.weak;
            if (this.score === 2) return this.labels.medium;
            if (this.score === 3) return this.labels.strong;
            return this.labels.very_strong;
        },
        barStateClass(segment) {
            if (this.score < segment) return '';
            return this.levelClass;
        }
    }"
    x-effect="syncFromServer(@js($initial))"
    x-on:fpp-password-generated.window="if ($event.detail && $event.detail.field === field) { $nextTick(() => syncFromInput()); }"
    class="fpp-pwd-strength"
>
    <div class="fpp-pwd-header">
        <div class="fpp-pwd-title">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="fpp-pwd-title-icon" aria-hidden="true">
                <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" />
            </svg>
            <span>{{ __('filament-password-policy::password-policy.strength.label') }}</span>
        </div>
        <span class="fpp-pwd-badge" :class="levelClass" x-text="levelLabel"></span>
    </div>

    <div class="fpp-pwd-bars" role="progressbar" :aria-valuenow="score" aria-valuemin="0" aria-valuemax="4">
        <div class="fpp-pwd-bar" :class="barStateClass(1)"></div>
        <div class="fpp-pwd-bar" :class="barStateClass(2)"></div>
        <div class="fpp-pwd-bar" :class="barStateClass(3)"></div>
        <div class="fpp-pwd-bar" :class="barStateClass(4)"></div>
    </div>

    <ul class="fpp-pwd-rules {{ $strong ? 'is-multi' : 'is-single' }}">
        <li class="fpp-pwd-rule" :class="{ 'is-met': hasMinLength }">
            <span class="fpp-pwd-rule-icon" aria-hidden="true">
                <svg x-show="hasMinLength" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                </svg>
                <svg x-show="! hasMinLength" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75">
                    <circle cx="10" cy="10" r="6.5" />
                </svg>
            </span>
            <span>{{ __('filament-password-policy::password-policy.strength.rules.min_length', ['min' => $minLen]) }}</span>
        </li>

        @if ($strong)
            <li class="fpp-pwd-rule" :class="{ 'is-met': hasUpper }">
                <span class="fpp-pwd-rule-icon" aria-hidden="true">
                    <svg x-show="hasUpper" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                    </svg>
                    <svg x-show="! hasUpper" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75">
                        <circle cx="10" cy="10" r="6.5" />
                    </svg>
                </span>
                <span>{{ __('filament-password-policy::password-policy.strength.rules.uppercase') }}</span>
            </li>
            <li class="fpp-pwd-rule" :class="{ 'is-met': hasLower }">
                <span class="fpp-pwd-rule-icon" aria-hidden="true">
                    <svg x-show="hasLower" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                    </svg>
                    <svg x-show="! hasLower" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75">
                        <circle cx="10" cy="10" r="6.5" />
                    </svg>
                </span>
                <span>{{ __('filament-password-policy::password-policy.strength.rules.lowercase') }}</span>
            </li>
            <li class="fpp-pwd-rule" :class="{ 'is-met': hasNumber }">
                <span class="fpp-pwd-rule-icon" aria-hidden="true">
                    <svg x-show="hasNumber" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                    </svg>
                    <svg x-show="! hasNumber" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75">
                        <circle cx="10" cy="10" r="6.5" />
                    </svg>
                </span>
                <span>{{ __('filament-password-policy::password-policy.strength.rules.number') }}</span>
            </li>
            <li class="fpp-pwd-rule" :class="{ 'is-met': hasSymbol }">
                <span class="fpp-pwd-rule-icon" aria-hidden="true">
                    <svg x-show="hasSymbol" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                    </svg>
                    <svg x-show="! hasSymbol" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75">
                        <circle cx="10" cy="10" r="6.5" />
                    </svg>
                </span>
                <span>{{ __('filament-password-policy::password-policy.strength.rules.symbol') }}</span>
            </li>
        @endif
    </ul>
</div>
