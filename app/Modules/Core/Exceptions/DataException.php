<?php

namespace App\Modules\Core\Exceptions;

use RuntimeException;

/** Lỗi sao lưu / gửi Drive có sẵn câu tiếng Việt để hiện thẳng cho người dùng. */
class DataException extends RuntimeException {}
