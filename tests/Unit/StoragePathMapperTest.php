<?php

namespace Tests\Unit;

use App\Support\StoragePathMapper;
use Tests\TestCase;

class StoragePathMapperTest extends TestCase
{
    public function test_maps_old_flat_folder_to_new_nested_folder(): void
    {
        $result = StoragePathMapper::map(
            'banners/b280e1bd-e519-41d0-9584-98391b88afa1.webp',
            'banners',
            'banners/original'
        );

        $this->assertSame('banners/original/b280e1bd-e519-41d0-9584-98391b88afa1.webp', $result);
    }

    public function test_maps_old_thumb_subfolder_to_new_sibling_thumbs_folder(): void
    {
        $result = StoragePathMapper::map(
            'banners/thumb/b280e1bd-e519-41d0-9584-98391b88afa1.webp',
            'banners/thumb',
            'banners/thumbs'
        );

        $this->assertSame('banners/thumbs/b280e1bd-e519-41d0-9584-98391b88afa1.webp', $result);
    }

    public function test_article_images_move_under_nested_images_original_folder(): void
    {
        $result = StoragePathMapper::map(
            'articles/uuid-x.webp',
            'articles',
            'articles/images/original'
        );

        $this->assertSame('articles/images/original/uuid-x.webp', $result);
    }

    /** Idempotent: jalan kedua kali pada path yang SUDAH baru tidak boleh mengubah apa pun. */
    public function test_path_already_in_new_format_is_left_untouched(): void
    {
        $alreadyNew = 'banners/original/uuid-x.webp';

        $result = StoragePathMapper::map($alreadyNew, 'banners', 'banners/original');

        $this->assertSame($alreadyNew, $result);
    }

    /** og_image_path dan payment_proof_path: old_prefix === new_prefix (tidak direstrukturisasi, cuma pindah disk). */
    public function test_identical_old_and_new_prefix_never_renames(): void
    {
        $path = 'payment-proofs/AbCdEf1234567890.jpg';

        $result = StoragePathMapper::map($path, 'payment-proofs', 'payment-proofs');

        $this->assertSame($path, $result);
    }

    public function test_unrecognized_path_shape_is_returned_unchanged(): void
    {
        $weird = 'some/unexpected/location.jpg';

        $result = StoragePathMapper::map($weird, 'banners', 'banners/original');

        $this->assertSame($weird, $result);
    }

    /** Prefix mirip tapi bukan folder yang sama tidak boleh salah tangkap (mis. 'banners-legacy' vs 'banners'). */
    public function test_similar_but_distinct_prefix_is_not_falsely_matched(): void
    {
        $path = 'banners-legacy/uuid.webp';

        $result = StoragePathMapper::map($path, 'banners', 'banners/original');

        $this->assertSame($path, $result);
    }

    public function test_leading_slash_on_input_path_is_tolerated(): void
    {
        $result = StoragePathMapper::map('/banners/uuid.webp', 'banners', 'banners/original');

        $this->assertSame('banners/original/uuid.webp', $result);
    }
}
