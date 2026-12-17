<?php

namespace Tests\Support;

use Illuminate\Http\Testing\File;

/**
 * A fake uploaded file whose store() deterministically returns false, the
 * documented (non-exception) failure mode of Illuminate\Http\UploadedFile::store(),
 * used to test ProductService's handling of a genuine storage failure
 * without relying on real disk-full/permission conditions.
 */
class FailingUploadedFile extends File
{
    public function store($path = '', $options = []): string|false
    {
        return false;
    }
}
