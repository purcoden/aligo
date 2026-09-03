<div class="product-description">
    <div class="product-description__title">{{ $detail['description']['title'] }}</div>
    <div class="product-description__body">
        <p>Langkah pembelian:</p>
        <ol>
            @foreach ($detail['description']['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
    </div>
</div>
