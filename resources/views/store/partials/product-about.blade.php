{{-- FAQ ringkas dari config/product_copy.php; blok artikel panjang tidak dirender di halaman produk. --}}
@if (! empty($copy['faq']))
<section class="product-about">
    <div class="ag-shell">
        <h3>Pertanyaan yang sering diajukan</h3>
        <div class="product-about__faq">
            @foreach ($copy['faq'] as [$question, $answer])
                <details>
                    <summary>{{ $question }}</summary>
                    <p>{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
@endif
