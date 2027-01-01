<?php

namespace App\Modules\Audit\Enums;

enum AuditAction: string
{
    case UserProfileChanged = 'user.profile_changed';
    case CompanyCreated = 'company.created';
    case CompanyChanged = 'company.changed';
    case MemberJoined = 'member.joined';
    case InvitationSent = 'invitation.sent';
    case InvitationResent = 'invitation.resent';
    case InvitationCancelled = 'invitation.cancelled';
    case JoinRequestApproved = 'join_request.approved';
    case JoinRequestDeclined = 'join_request.declined';
    case ProvisioningRetried = 'provisioning.retried';
    case ReconciliationStarted = 'reconciliation.started';
    case ReportExported = 'report.exported';
    case WebhookEventRetried = 'webhook_event.retried';
    case MembershipSuspended = 'membership.suspended';
    case MembershipSuspensionLifted = 'membership.suspension_lifted';
    case TrainingRoleChanged = 'training_role.changed';
    case AccessRoleGranted = 'access_role.granted';
    case AccessRoleRevoked = 'access_role.revoked';
    case RoleRequested = 'role_request.created';
    case RoleRequestApproved = 'role_request.approved';
    case RoleRequestRejected = 'role_request.rejected';
    case RoleRequestCancelled = 'role_request.cancelled';
    case EntitlementChanged = 'entitlement.changed';
    case CourseCreated = 'course.created';
    case CourseUpdated = 'course.updated';
    case CourseStatusChanged = 'course.status_changed';
    case CourseImageChanged = 'course.image_changed';
    case CourseDeleted = 'course.deleted';
    case CoursePrerequisiteAdded = 'course.prerequisite_added';
    case CoursePrerequisiteRemoved = 'course.prerequisite_removed';
    case CourseAvailabilityChanged = 'course.availability_changed';
    case CourseContentChanged = 'course.content_changed';
    case CourseCategoryChanged = 'course_category.changed';
    case CertificateDesignCreated = 'certificate_design.created';
    case CertificateDesignChanged = 'certificate_design.changed';
    case CertificateDesignDeleted = 'certificate_design.deleted';
    case CertificateSettingsChanged = 'certificate_settings.changed';
    case GroupCreated = 'group.created';
    case GroupChanged = 'group.changed';
    case GroupArchived = 'group.archived';
    case GroupMembersAdded = 'group.members_added';
    case GroupMemberRemoved = 'group.member_removed';
    case DepartmentManagerAppointed = 'department.manager_appointed';
    case DepartmentManagerDismissed = 'department.manager_dismissed';
    case MembersEnrolled = 'enrollment_batch.created';
    case InvitationCoursesAdded = 'invitation.courses_added';
    case EnrollmentStatusChanged = 'enrollment.status_changed';
    case EnrollmentDueDateChanged = 'enrollment.due_date_changed';
    case EnrollmentRenewed = 'enrollment.renewed';
    case QuizAttemptAllowed = 'quiz.attempt_allowed';
    case QuizSettingsChanged = 'quiz_settings.changed';
    case RuleCreated = 'assignment_rule.created';
    case RuleTurned = 'assignment_rule.turned';
    case RulesApplied = 'assignment_rule.applied';
    case CompanyLogoChanged = 'company.logo_changed';
    case LeaderboardTurned = 'company.leaderboard_turned';
    case SessionCreated = 'training_session.created';
    case SessionChanged = 'training_session.changed';
    case SessionCancelled = 'training_session.cancelled';
    case SessionJoined = 'training_session.place_taken';
    case SessionLeft = 'training_session.place_given_back';
    case AttendanceNoted = 'training_session.attendance_noted';
    case PolicyCreated = 'policy.created';
    case PolicyChanged = 'policy.changed';
    case PolicyPublished = 'policy.published';
    case PolicyArchived = 'policy.archived';
    case PolicyDeleted = 'policy.deleted';
    case PathCreated = 'learning_path.created';
    case PathChanged = 'learning_path.changed';
    case PathDeleted = 'learning_path.deleted';
    case PathJoined = 'learning_path.people_added';
    case PathLeft = 'learning_path.person_removed';
    case MoodleImportStarted = 'moodle_import.started';
    case MoodleExportUploaded = 'moodle_export.uploaded';
    case MoodleExportDeleted = 'moodle_export.deleted';
    case BannerCreated = 'banner.created';
    case BannerChanged = 'banner.changed';
    case BannerDeleted = 'banner.deleted';
    case PlatformAdminGranted = 'platform_admin.granted';
    case PlatformAdminRevoked = 'platform_admin.revoked';
    case SubAdminGranted = 'sub_admin.granted';
    case SubAdminChanged = 'sub_admin.changed';
    case SubAdminRevoked = 'sub_admin.revoked';

    /** "role_request.approved" becomes "Role request: approved". */
    public function label(): string
    {
        return str($this->value)->replace('.', ': ')->replace('_', ' ')->ucfirst()->toString();
    }
}
