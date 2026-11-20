{{-- Two buttons: বাংলা | English. Posts to locale.update (saved on the user, or in the session for guests). --}}
<div {{ $attributes->merge(['class' => 'flex gap-1']) }} data-test="language-switcher">
    @foreach (__('app.languages') as $code => $label)
        <form method="POST" action="{{ route('locale.update', $code) }}">
            @csrf
            <button type="submit"
                    @class([
                        'min-h-10 rounded-lg px-3 text-sm font-medium transition',
                        'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900' => app()->getLocale() === $code,
                        'text-zinc-600 hover:bg-zinc-200 dark:text-zinc-300 dark:hover:bg-zinc-700' => app()->getLocale() !== $code,
                    ])
                    @if (app()->getLocale() === $code) aria-current="true" @endif>
                {{ $label }}
            </button>
        </form>
    @endforeach
</div>
