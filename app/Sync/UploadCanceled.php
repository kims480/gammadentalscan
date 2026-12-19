<?php

namespace App\Sync;

/** Somebody pressed Cancel on the upload monitor while a push was running. */
class UploadCanceled extends \RuntimeException
{
}
