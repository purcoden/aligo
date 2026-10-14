@php $narrative = \App\Support\ProductNarrative::build($detail); @endphp
<section class="product-about">
    <div class="ag-shell">
        <h2>{{ $narrative['heading'] }}</h2>
        @foreach ($narrative['paragraphs'] as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
        <h3>Tips sebelum memesan</h3>
        <ul>
            @foreach ($narrative['tips'] as $tip)
                <li>{{ $tip }}</li>
            @endforeach
        </ul>
    </div>
</section>
