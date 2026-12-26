<?php

namespace App;

/**
 * Where a duel stands. A pending request past its expires_at has lapsed; nothing needs to mark it.
 */
enum DuelStatus: string
{
    case Pending = 'pending';
    case Fought = 'fought';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
}
