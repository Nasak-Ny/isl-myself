<?php

namespace App\Support;

enum AdminAuditAction: string
{
    case CapabilityGranted = 'capability_granted';
    case CapabilityRevoked = 'capability_revoked';
    case AccountSuspended = 'account_suspended';
    case AccountReactivated = 'account_reactivated';
}
