{{-- Narasi SEO manual dari config/product_copy.php; hanya dirender bila produknya terdaftar. --}}
<section class="product-about">
    <div class="ag-shell">
        <h2>{{ $copy['heading'] }}</h2>
        @foreach ($copy['body'] as $block)
            @if (isset($block['p']))
                <p>{{ $block['p'] }}</p>
            @elseif (isset($block['h3']))
                <h3>{{ $block['h3'] }}</h3>
            @elseif (isset($block['ul']))
                <ul>
                    @foreach ($block['ul'] as $li)
                        <li>{{ $li }}</li>
                    @endforeach
                </ul>
            @endif
        @endforeach

        @if (! empty($copy['faq']))
            <h3>Pertanyaan yang sering diajukan</h3>
            <div class="product-about__faq">
                @foreach ($copy['faq'] as [$question, $answer])
                    <details>
                        <summary>{{ $question }}</summary>
                        <p>{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        @endif

        @if (! empty($copy['links']))
            <h3>Layanan &amp; Panduan Terkait</h3>
            <ul>
                @foreach ($copy['links'] as [$label, $href])
                    <li><a href="{{ $href }}">{{ $label }}</a></li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
