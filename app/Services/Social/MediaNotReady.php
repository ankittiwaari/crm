<?php

namespace App\Services\Social;

use RuntimeException;

/**
 * The network is still processing an uploaded video; publishing has to be tried again shortly.
 */
class MediaNotReady extends RuntimeException {}
