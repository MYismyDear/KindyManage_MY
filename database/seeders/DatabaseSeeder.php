<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Database\DB;
use App\Helpers\Config;

final class DatabaseSeeder
{
    public static function run(): void
    {
        self::seedRolesAndPermissions();
        self::seedSubscriptionPlans();
        self::seedEmailTemplates();
    }

    private static function seedRolesAndPermissions(): void
    {
        $now = utc_now();

        $roles = [
            ['slug' => 'super_admin', 'name' => 'Platform Super Admin'],
            ['slug' => 'owner', 'name' => 'Kindergarten Owner'],
            ['slug' => 'branch_manager', 'name' => 'Branch Manager'],
            ['slug' => 'admin_staff', 'name' => 'Administrative Staff'],
            ['slug' => 'teacher', 'name' => 'Teacher'],
            ['slug' => 'assistant_teacher', 'name' => 'Assistant Teacher'],
            ['slug' => 'finance', 'name' => 'Finance Staff'],
            ['slug' => 'parent', 'name' => 'Parent / Guardian'],
        ];

        foreach ($roles as $role) {
            $exists = DB::fetchOne('SELECT id FROM roles WHERE slug = :s', ['s' => $role['slug']]);
            if ($exists === null) {
                DB::insert(
                    'INSERT INTO roles (slug, name, is_system, created_at) VALUES (:s, :n, 1, :ts)',
                    ['s' => $role['slug'], 'n' => $role['name'], 'ts' => $now]
                );
            }
        }

        $permissions = [
            ['platform.manage', 'platform', 'Manage organizations, plans, and platform security'],
            ['org.manage', 'organization', 'Manage organization profile and settings'],
            ['branches.manage', 'organization', 'Manage kindergarten branches'],
            ['staff.manage', 'users', 'Invite, suspend, and manage staff accounts'],
            ['classes.manage', 'academic', 'Create classes and assign teachers'],
            ['classes.view_assigned', 'academic', 'View assigned classes'],
            ['students.manage', 'academic', 'Enroll, edit, and archive students'],
            ['students.view', 'academic', 'View authorized student profiles'],
            ['guardians.manage', 'academic', 'Manage guardians and child links'],
            ['attendance.record', 'academic', 'Record and update daily attendance'],
            ['attendance.view', 'academic', 'View attendance records'],
            ['reports.create', 'academic', 'Create daily student reports'],
            ['reports.view', 'academic', 'View authorized daily student reports'],
            ['finance.manage', 'finance', 'Manage fees, payments, and receipts'],
            ['finance.view', 'finance', 'View fee statements and payment history'],
            ['email.connect', 'communication', 'Connect personal Gmail/Outlook OAuth account'],
            ['email.send', 'communication', 'Compose and send parent emails'],
            ['announcements.manage', 'communication', 'Publish announcements and events'],
            ['announcements.view', 'communication', 'View announcements and events'],
            ['subscription.manage', 'billing', 'Manage organization subscription plan'],
            ['audit.view', 'security', 'View organization audit logs'],
            ['parent.portal', 'parent', 'Access authorized children portal data'],
        ];

        foreach ($permissions as [$slug, $module, $desc]) {
            $exists = DB::fetchOne('SELECT id FROM permissions WHERE slug = :s', ['s' => $slug]);
            if ($exists === null) {
                DB::insert(
                    'INSERT INTO permissions (slug, module, description) VALUES (:s, :m, :d)',
                    ['s' => $slug, 'm' => $module, 'd' => $desc]
                );
            }
        }

        $roleMap = [
            'super_admin' => ['platform.manage'],
            'owner' => [
                'org.manage', 'branches.manage', 'staff.manage', 'classes.manage', 'classes.view_assigned',
                'students.manage', 'students.view', 'guardians.manage', 'attendance.record', 'attendance.view',
                'reports.create', 'reports.view', 'finance.manage', 'finance.view', 'email.connect',
                'email.send', 'announcements.manage', 'announcements.view', 'subscription.manage', 'audit.view',
            ],
            'branch_manager' => [
                'branches.manage', 'staff.manage', 'classes.manage', 'classes.view_assigned',
                'students.manage', 'students.view', 'guardians.manage', 'attendance.record', 'attendance.view',
                'reports.create', 'reports.view', 'finance.view', 'email.connect', 'email.send',
                'announcements.manage', 'announcements.view',
            ],
            'admin_staff' => [
                'classes.manage', 'classes.view_assigned', 'students.manage', 'students.view',
                'guardians.manage', 'attendance.view', 'reports.view', 'email.connect', 'email.send',
                'announcements.manage', 'announcements.view',
            ],
            'teacher' => [
                'classes.view_assigned', 'students.view', 'attendance.record', 'attendance.view',
                'reports.create', 'reports.view', 'email.connect', 'email.send', 'announcements.view',
            ],
            'assistant_teacher' => [
                'classes.view_assigned', 'students.view', 'attendance.record', 'attendance.view',
                'reports.create', 'reports.view', 'announcements.view',
            ],
            'finance' => [
                'students.view', 'finance.manage', 'finance.view', 'email.connect', 'email.send',
                'announcements.view', 'audit.view',
            ],
            'parent' => [
                'parent.portal', 'students.view', 'attendance.view', 'reports.view',
                'finance.view', 'announcements.view',
            ],
        ];

        $roleIds = array_column(DB::fetchAll('SELECT id, slug FROM roles'), 'id', 'slug');
        $permIds = array_column(DB::fetchAll('SELECT id, slug FROM permissions'), 'id', 'slug');

        foreach ($roleMap as $roleSlug => $permSlugs) {
            $rId = (int) ($roleIds[$roleSlug] ?? 0);
            if ($rId === 0) {
                continue;
            }
            foreach ($permSlugs as $pSlug) {
                $pId = (int) ($permIds[$pSlug] ?? 0);
                if ($pId === 0) {
                    continue;
                }
                $exists = DB::fetchOne(
                    'SELECT role_id FROM role_permissions WHERE role_id = :r AND permission_id = :p',
                    ['r' => $rId, 'p' => $pId]
                );
                if ($exists === null) {
                    DB::insert(
                        'INSERT INTO role_permissions (role_id, permission_id) VALUES (:r, :p)',
                        ['r' => $rId, 'p' => $pId]
                    );
                }
            }
        }
    }

    private static function seedSubscriptionPlans(): void
    {
        $plans = (array) Config::get('subscriptions.plans', []);
        $now = utc_now();

        foreach ($plans as $plan) {
            $exists = DB::fetchOne('SELECT id FROM subscription_plans WHERE slug = :s', ['s' => $plan['slug']]);
            if ($exists === null) {
                DB::insert(
                    'INSERT INTO subscription_plans (slug, name_en, name_zh, monthly_price_myr, annual_price_myr, max_students, max_branches, is_active, created_at)
                     VALUES (:slug, :ne, :nz, :mp, :ap, :ms, :mb, 1, :ts)',
                    [
                        'slug' => $plan['slug'],
                        'ne' => $plan['name_en'],
                        'nz' => $plan['name_zh'],
                        'mp' => $plan['monthly_price_myr'],
                        'ap' => $plan['annual_price_myr'],
                        'ms' => $plan['max_students'],
                        'mb' => $plan['max_branches'],
                        'ts' => $now,
                    ]
                );
            }
        }
    }

    private static function seedEmailTemplates(): void
    {
        $now = utc_now();
        $templates = [
            [
                'absence_notification', 'en', 'Absence Notification',
                'Absence Notice for {{student_name}} ({{date}})',
                '<p>Dear {{guardian_name}},</p><p>We noticed that <strong>{{student_name}}</strong> was absent from class today ({{date}}). Please let us know if everything is alright or if your child is resting at home.</p><p>Warm regards,<br>{{organization_name}}</p>'
            ],
            [
                'absence_notification', 'zh-CN', '缺勤关怀通知',
                '学生缺勤关怀通知：{{student_name}} ({{date}})',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>今日（{{date}}）我们留意到 <strong>{{student_name}}</strong> 未到校上课。如孩子在家休息或有任何需要协助之处，欢迎随时与我们联系。</p><p>祝安好，<br>{{organization_name}}</p>'
            ],
            [
                'monthly_fee_reminder', 'en', 'Monthly Fee Reminder',
                'Monthly Tuition Reminder - {{student_name}} ({{month}})',
                '<p>Dear {{guardian_name}},</p><p>This is a friendly reminder that the tuition fee of <strong>{{amount}}</strong> for <strong>{{student_name}}</strong> ({{month}}) is due on {{due_date}}.</p><p>Thank you for your continued support.<br>{{organization_name}}</p>'
            ],
            [
                'monthly_fee_reminder', 'zh-CN', '每月学费提醒',
                '每月学费提醒：{{student_name}} ({{month}})',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>温馨提醒，<strong>{{student_name}}</strong> {{month}} 的学费金额为 <strong>{{amount}}</strong>，截止日期为 {{due_date}}。</p><p>感谢您的支持与配合。<br>{{organization_name}}</p>'
            ],
            [
                'payment_confirmation', 'en', 'Payment Confirmation',
                'Payment Receipt {{receipt_number}} - {{student_name}}',
                '<p>Dear {{guardian_name}},</p><p>We have received your payment of <strong>{{amount}}</strong> for <strong>{{student_name}}</strong>. Receipt Number: <strong>{{receipt_number}}</strong>.</p><p>Thank you!<br>{{organization_name}}</p>'
            ],
            [
                'payment_confirmation', 'zh-CN', '收款确认通知',
                '缴费收据确认 {{receipt_number}} - {{student_name}}',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>我们已收到您为 <strong>{{student_name}}</strong> 缴付的款项 <strong>{{amount}}</strong>，收据编号为 <strong>{{receipt_number}}</strong>。</p><p>谢谢您！<br>{{organization_name}}</p>'
            ],
            [
                'school_event', 'en', 'School Event Announcement',
                'Upcoming Event: {{event_title}}',
                '<p>Dear {{guardian_name}},</p><p>We are excited to invite you and {{student_name}} to <strong>{{event_title}}</strong> on {{event_date}} at {{event_location}}.</p><p>{{details}}</p><p>Best regards,<br>{{organization_name}}</p>'
            ],
            [
                'school_event', 'zh-CN', '校园活动通知',
                '校园活动邀请：{{event_title}}',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>诚挚邀请您与 {{student_name}} 参加 <strong>{{event_title}}</strong>，活动时间为 {{event_date}}，地点：{{event_location}}。</p><p>{{details}}</p><p>谨上，<br>{{organization_name}}</p>'
            ],
            [
                'parent_teacher_meeting', 'en', 'Parent-Teacher Meeting',
                'Parent-Teacher Meeting Invitation for {{student_name}}',
                '<p>Dear {{guardian_name}},</p><p>You are invited to a Parent-Teacher Meeting to discuss {{student_name}}\'s learning progress on {{date}}.</p><p>Warm regards,<br>{{organization_name}}</p>'
            ],
            [
                'parent_teacher_meeting', 'zh-CN', '家长教师面谈邀请',
                '家长教师面谈会邀请：{{student_name}}',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>诚邀您于 {{date}} 出席家长教师面谈会，一同了解 {{student_name}} 近期的学习与成长表现。</p><p>谨上，<br>{{organization_name}}</p>'
            ],
            [
                'emergency_announcement', 'en', 'Emergency Announcement',
                'URGENT Notice from {{organization_name}}',
                '<p>Dear {{guardian_name}},</p><p><strong>Important Notice:</strong> {{message}}</p><p>Please contact the school office immediately if assistance is needed.<br>{{organization_name}}</p>'
            ],
            [
                'emergency_announcement', 'zh-CN', '紧急通知',
                '紧急通知 - {{organization_name}}',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p><strong>紧急重要通知：</strong>{{message}}</p><p>如有任何疑问，请立即联系园方办公室。<br>{{organization_name}}</p>'
            ],
            [
                'daily_student_report', 'en', 'Daily Student Report',
                'Daily Growth Report for {{student_name}} ({{date}})',
                '<p>Dear {{guardian_name}},</p><p>Here is {{student_name}}\'s summary for {{date}}: Mood: {{mood}}, Meals: {{meals}}, Nap: {{nap_minutes}} mins.</p><p>Teacher Remarks: {{remarks}}</p><p>Regards,<br>{{organization_name}}</p>'
            ],
            [
                'daily_student_report', 'zh-CN', '学生每日成长报告',
                '每日成长报告：{{student_name}} ({{date}})',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>{{student_name}} 今日（{{date}}）在园表现：情绪：{{mood}}，饮食：{{meals}}，午睡：{{nap_minutes}} 分钟。</p><p>老师评语：{{remarks}}</p><p>谨上，<br>{{organization_name}}</p>'
            ],
            [
                'general_announcement', 'en', 'General Announcement',
                'Announcement: {{subject}}',
                '<p>Dear {{guardian_name}},</p><p>{{message}}</p><p>Warm regards,<br>{{organization_name}}</p>'
            ],
            [
                'general_announcement', 'zh-CN', '一般校园公告',
                '校园公告：{{subject}}',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>{{message}}</p><p>谨上，<br>{{organization_name}}</p>'
            ],
            [
                'registration_confirmation', 'en', 'Registration Confirmation',
                'Welcome to {{organization_name}} - Enrollment Confirmed',
                '<p>Dear {{guardian_name}},</p><p>Welcome! {{student_name}}\'s enrollment at {{organization_name}} has been confirmed.</p><p>Best regards,<br>{{organization_name}}</p>'
            ],
            [
                'registration_confirmation', 'zh-CN', '入学注册确认',
                '欢迎加入 {{organization_name}} - 入学确认通知',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>欢迎您！{{student_name}} 在 {{organization_name}} 的入学注册已确认完成。</p><p>谨上，<br>{{organization_name}}</p>'
            ],
            [
                'overdue_payment', 'en', 'Overdue Payment Notification',
                'Overdue Fee Notice for {{student_name}}',
                '<p>Dear {{guardian_name}},</p><p>Our records show an overdue balance of <strong>{{amount}}</strong> for {{student_name}} (due {{due_date}}). Kindly settle this at your earliest convenience.</p><p>Regards,<br>{{organization_name}}</p>'
            ],
            [
                'overdue_payment', 'zh-CN', '逾期学费提醒',
                '逾期学费通知：{{student_name}}',
                '<p>尊敬的 {{guardian_name}} 您好：</p><p>系统显示 {{student_name}} 尚有一笔逾期学费 <strong>{{amount}}</strong>（原定截止日 {{due_date}}），请您尽快安排缴付，谢谢配合。</p><p>谨上，<br>{{organization_name}}</p>'
            ],
        ];

        foreach ($templates as [$key, $lang, $name, $subject, $body]) {
            $exists = DB::fetchOne(
                'SELECT id FROM email_templates WHERE organization_id IS NULL AND template_key = :k AND language = :l',
                ['k' => $key, 'l' => $lang]
            );
            if ($exists === null) {
                DB::insert(
                    'INSERT INTO email_templates (organization_id, template_key, language, name, subject, body_html, created_at, updated_at)
                     VALUES (NULL, :k, :l, :n, :s, :b, :ca, :ua)',
                    ['k' => $key, 'l' => $lang, 'n' => $name, 's' => $subject, 'b' => $body, 'ca' => $now, 'ua' => $now]
                );
            }
        }
    }
}
