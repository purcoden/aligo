@section('title', 'Design Prep')
<x-app-layout>

    @include('produksi.partials.stage-page-styles')

    @include('produksi.partials.stage-queue', [
        'title' => 'Design Prep',
        'subtitle' => 'Tahap 1 — tim Designer menyiapkan file design sesuai SPK',
        'moduleSlug' => 'produksi-design-prep',
        'indexRoute' => route('produksi.design_prep.index'),
        'baseUrl' => url('/produksi/design-prep'),
        'monitoringUrl' => route('produksi.design_prep.monitoring'),
        'driveUrl' => config('produksi.drive_folder_url'),
        'tableId' => 'designTable',
        'operatorLabel' => 'Nama Designer',
        'statsIcon' => 'fa-pen-ruler',
        'statsLabel' => 'Antrian Design Prep',
        'showProgress' => true,
        'allowDelete' => true,
        'companies' => $companies,
    ])

    @include('produksi.design-prep.modals')

</x-app-layout>
