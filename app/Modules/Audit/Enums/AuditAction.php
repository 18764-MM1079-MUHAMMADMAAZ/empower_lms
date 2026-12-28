<?php

namespace App\Modules\Audit\Enums;

enum AuditAction: string
{
    case UserProfileChanged = 'user.profile_changed';
    case MembershipSuspended = 'membership.suspended';
    case MembershipSuspensionLifted = 'membership.suspension_lifted';
    case AccessRoleGranted = 'access_role.granted';
    case AccessRoleRevoked = 'access_role.revoked';
    case EntitlementChanged = 'entitlement.changed';
    case PlatformAdminGranted = 'platform_admin.granted';
    case PlatformAdminRevoked = 'platform_admin.revoked';
}
