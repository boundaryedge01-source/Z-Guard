import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import 'core/api_client.dart';
import 'core/config.dart';
import 'core/router.dart';
import 'core/theme.dart';
import 'features/auth/auth_controller.dart';
import 'features/auth/auth_repository.dart';
import 'features/notifications/alerts.dart';

class ZGuardApp extends ConsumerStatefulWidget {
  const ZGuardApp({super.key});

  @override
  ConsumerState<ZGuardApp> createState() => _ZGuardAppState();
}

class _ZGuardAppState extends ConsumerState<ZGuardApp> {
  StreamSubscription<String>? _tokenRefresh;
  String? _registeredFor;

  @override
  void initState() {
    super.initState();
    Alerts.instance.pendingRoute.addListener(_openPendingRoute);
    ref.listenManual(authControllerProvider, (_, next) => _onSession(next.value), fireImmediately: true);
  }

  @override
  void dispose() {
    Alerts.instance.pendingRoute.removeListener(_openPendingRoute);
    _tokenRefresh?.cancel();
    super.dispose();
  }

  /// Sesudah login: minta izin notifikasi dan daftarkan HP ke server. Sesudah logout: hapus pengingat patroli.
  Future<void> _onSession(AuthSession? session) async {
    if (session == null) {
      _registeredFor = null;
      await _tokenRefresh?.cancel();
      _tokenRefresh = null;
      await Alerts.instance.cancelPatrol();
      return;
    }
    if (_registeredFor == session.token) {
      return;
    }
    _registeredFor = session.token;
    _openPendingRoute();
    await Alerts.instance.requestPermission();
    final repository = ref.read(authRepositoryProvider);
    Future<void> register(String? token) async {
      if (token == null) {
        return;
      }
      try {
        await repository.registerDevice(token);
      } catch (error) {
        debugPrint('Pendaftaran notifikasi gagal: $error');
      }
    }

    await register(await Alerts.instance.deviceToken());
    await _tokenRefresh?.cancel();
    _tokenRefresh = Alerts.instance.tokenRefresh.listen(register);
  }

  /// Buka halaman dari notifikasi yang diketuk, setelah user login.
  void _openPendingRoute() {
    final route = Alerts.instance.pendingRoute.value;
    if (route == null || ref.read(authControllerProvider).value == null) {
      return;
    }
    Alerts.instance.pendingRoute.value = null;
    WidgetsBinding.instance.addPostFrameCallback((_) => ref.read(routerProvider).push(route));
  }

  @override
  Widget build(BuildContext context) {
    final router = ref.watch(routerProvider);

    return MaterialApp.router(
      title: AppConfig.appName,
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      routerConfig: router,
      locale: const Locale('id', 'ID'),
      supportedLocales: const [Locale('id', 'ID')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
    );
  }
}

/// Override yang menyambungkan 401 dari API ke logout otomatis, dan 403 "wajib 2FA" ke halaman Pasang 2FA.
final appOverrides = [
  unauthorizedHandlerProvider.overrideWith(
    (ref) => () => ref.read(authControllerProvider.notifier).sessionExpired(),
  ),
  mfaSetupRequiredHandlerProvider.overrideWith(
    (ref) => () => ref.read(authControllerProvider.notifier).requireMfaSetup(),
  ),
];
