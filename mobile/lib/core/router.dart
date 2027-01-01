import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../features/approvals/approvals_page.dart';
import '../features/assets/my_assets_page.dart';
import '../features/attendance/attendance_page.dart';
import '../features/attendance/attendance_repository.dart';
import '../features/auth/auth_controller.dart';
import '../features/auth/login_page.dart';
import '../features/auth/two_factor_page.dart';
import '../features/history/history_page.dart';
import '../features/home/home_page.dart';
import '../features/notifications/notifications_page.dart';
import '../features/patrol/patrol_pages.dart';
import '../features/patrol/patrol_scan_page.dart';
import '../features/payslips/payslip_detail_page.dart';
import '../features/payslips/payslip_list_page.dart';
import '../features/profile/change_password_page.dart';
import '../features/profile/profile_page.dart';
import '../features/reports/reports_pages.dart';
import '../features/requests/request_detail_page.dart';
import '../features/requests/request_form_page.dart';
import '../features/requests/request_list_page.dart';
import '../features/requests/request_models.dart';
import '../features/security/two_factor_setup_page.dart';
import '../features/shell/main_shell.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final auth = ValueNotifier<AsyncValue<AuthSession?>>(ref.read(authControllerProvider));
  ref
    ..listen(authControllerProvider, (_, next) => auth.value = next)
    ..onDispose(auth.dispose);

  final router = GoRouter(
    initialLocation: '/home',
    refreshListenable: auth,
    redirect: (context, state) {
      final session = auth.value;
      final location = state.matchedLocation;
      if (session.isLoading && !session.hasValue) {
        return location == '/splash' ? null : '/splash';
      }
      final current = session.value;
      if (current == null) {
        return location.startsWith('/login') ? null : '/login';
      }
      // Atasan yang belum memasang 2FA hanya boleh membuka halaman Pasang 2FA.
      if (current.mfaSetupRequired) {
        return location == '/security/2fa' ? null : '/security/2fa';
      }
      if (location.startsWith('/login') || location == '/splash') {
        return '/home';
      }

      return null;
    },
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const _SplashPage()),
      GoRoute(
        path: '/login',
        builder: (_, _) => const LoginPage(),
        routes: [
          GoRoute(
            path: 'verify',
            redirect: (_, state) => state.extra is String ? null : '/login',
            builder: (_, state) => TwoFactorPage(challenge: state.extra! as String),
          ),
        ],
      ),
      GoRoute(path: '/security/2fa', builder: (_, _) => const TwoFactorSetupPage()),
      GoRoute(
        path: '/attendance/:type',
        builder: (_, state) => AttendancePage(
          type: state.pathParameters['type'] == 'out' ? AttendanceType.checkOut : AttendanceType.checkIn,
        ),
      ),
      GoRoute(path: '/profile/password', builder: (_, _) => const ChangePasswordPage()),
      GoRoute(path: '/notifications', builder: (_, _) => const NotificationsPage()),
      GoRoute(path: '/approvals', builder: (_, _) => const ApprovalsPage()),
      GoRoute(path: '/assets', builder: (_, _) => const MyAssetsPage()),
      GoRoute(
        path: '/patrol',
        builder: (_, _) => const PatrolTodayPage(),
        routes: [
          GoRoute(path: 'scan', builder: (_, _) => const PatrolScanPage()),
          GoRoute(path: 'team', builder: (_, _) => const TeamPatrolPage()),
          GoRoute(
            path: 'rounds/:id',
            builder: (_, state) => PatrolRoundPage(id: int.parse(state.pathParameters['id']!)),
          ),
        ],
      ),
      GoRoute(
        path: '/reports',
        builder: (_, _) => const ReportsPage(),
        routes: [
          GoRoute(path: 'new', builder: (_, _) => const ReportFormPage()),
          GoRoute(
            path: ':id',
            builder: (_, state) => ReportDetailPage(id: int.parse(state.pathParameters['id']!)),
          ),
        ],
      ),
      GoRoute(
        path: '/payslips',
        builder: (_, _) => const PayslipListPage(),
        routes: [
          GoRoute(
            path: ':id',
            builder: (_, state) => PayslipDetailPage(id: int.parse(state.pathParameters['id']!)),
          ),
        ],
      ),
      GoRoute(
        path: '/approvals/:kind/:id',
        builder: (_, state) => RequestDetailPage(
          kind: RequestKind.parse(state.pathParameters['kind']),
          id: int.parse(state.pathParameters['id']!),
        ),
      ),
      GoRoute(
        path: '/requests/:kind',
        builder: (_, state) => RequestListPage(kind: RequestKind.parse(state.pathParameters['kind'])),
        routes: [
          GoRoute(
            path: 'new',
            builder: (_, state) => RequestFormPage(
              kind: RequestKind.parse(state.pathParameters['kind']),
              initialDate: DateTime.tryParse(state.uri.queryParameters['date'] ?? ''),
            ),
          ),
          GoRoute(
            path: ':id',
            builder: (_, state) => RequestDetailPage(
              kind: RequestKind.parse(state.pathParameters['kind']),
              id: int.parse(state.pathParameters['id']!),
            ),
            routes: [
              GoRoute(
                path: 'edit',
                builder: (_, state) {
                  final kind = RequestKind.parse(state.pathParameters['kind']);
                  final initial = state.extra;

                  // Tanpa data awal (mis. dibuka ulang dari link) tampilkan detailnya saja.
                  return initial is EmployeeRequest
                      ? RequestFormPage(kind: kind, initial: initial)
                      : RequestDetailPage(kind: kind, id: int.parse(state.pathParameters['id']!));
                },
              ),
            ],
          ),
        ],
      ),
      StatefulShellRoute.indexedStack(
        builder: (_, _, shell) => MainShell(shell: shell),
        branches: [
          StatefulShellBranch(routes: [GoRoute(path: '/home', builder: (_, _) => const HomePage())]),
          StatefulShellBranch(routes: [GoRoute(path: '/history', builder: (_, _) => const HistoryPage())]),
          StatefulShellBranch(routes: [GoRoute(path: '/profile', builder: (_, _) => const ProfilePage())]),
        ],
      ),
    ],
  );
  ref.onDispose(router.dispose);

  return router;
});

class _SplashPage extends StatelessWidget {
  const _SplashPage();

  @override
  Widget build(BuildContext context) {
    return const Scaffold(body: Center(child: CircularProgressIndicator()));
  }
}
