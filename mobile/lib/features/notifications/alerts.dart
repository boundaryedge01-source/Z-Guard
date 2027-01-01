import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:timezone/data/latest.dart' as tz_data;
import 'package:timezone/timezone.dart' as tz;

import '../../core/config.dart';
import '../patrol/patrol_models.dart';

/// Pengingat patroli yang dijadwalkan di HP, satu untuk awal ronde dan satu 30 menit sebelum ronde berakhir.
@immutable
class PatrolReminder {
  const PatrolReminder({required this.id, required this.at, required this.title, required this.body});

  final int id;

  /// Waktu sebenarnya (UTC).
  final DateTime at;
  final String title;
  final String body;
}

/// Susun pengingat untuk ronde yang belum selesai dan belum lewat. Fungsi murni agar bisa diuji.
List<PatrolReminder> patrolReminders(PatrolToday today, DateTime now) {
  if (!today.isCheckedIn) {
    return const [];
  }
  final reminders = <PatrolReminder>[];
  for (final round in today.rounds) {
    if (round.status == PatrolStatus.done || round.status == PatrolStatus.missed || round.status == PatrolStatus.partial) {
      continue;
    }
    final label = 'Ronde ${round.roundNo} dari ${round.roundsTotal}';
    final window = '${_hm(round.windowStart)}–${_hm(round.windowEnd)}';
    if (round.startsAt.isAfter(now)) {
      reminders.add(PatrolReminder(
        id: Alerts.patrolIdBase + round.roundNo * 2,
        at: round.startsAt,
        title: 'Waktunya patroli',
        body: '$label, $window. Pindai ${round.checkpointsTotal} titik patroli.',
      ));
    }
    final warnAt = round.endsAt.subtract(const Duration(minutes: 30));
    if (warnAt.isAfter(now) && warnAt.isAfter(round.startsAt)) {
      reminders.add(PatrolReminder(
        id: Alerts.patrolIdBase + round.roundNo * 2 + 1,
        at: warnAt,
        title: 'Patroli berakhir 30 menit lagi',
        body: '$label selesai pukul ${_hm(round.windowEnd)}. Pastikan semua titik sudah dipindai.',
      ));
    }
  }

  return reminders;
}

String _hm(DateTime value) => '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';

/// Notifikasi di HP: pengingat patroli (lokal, tanpa server) dan notifikasi laporan dari server (Firebase).
/// Keduanya opsional: bila gagal disiapkan, aplikasi tetap berjalan seperti biasa.
class Alerts {
  Alerts._();

  static final instance = Alerts._();

  /// Rentang id notifikasi pengingat patroli (maksimal 40 ronde per shift).
  static const patrolIdBase = 7000;
  static const _patrolIdEnd = patrolIdBase + 100;

  static const _patrolChannel = AndroidNotificationChannel(
    'patroli',
    'Pengingat patroli',
    description: 'Jadwal ronde patroli dan batas waktunya',
    importance: Importance.high,
  );

  static const _reportChannel = AndroidNotificationChannel(
    'laporan',
    'Laporan & perintah',
    description: 'Temuan, perintah atasan, laporan pos, dan persetujuan',
    importance: Importance.high,
  );

  final _local = FlutterLocalNotificationsPlugin();
  bool _localReady = false;
  bool _pushReady = false;

  /// Rute yang diminta notifikasi yang diketuk (mis. /reports/12); router membukanya lalu mengosongkan.
  final pendingRoute = ValueNotifier<String?>(null);

  bool get pushReady => _pushReady;

  Future<void> init() async {
    await _initLocal();
    await _initPush();
  }

  Future<void> _initLocal() async {
    try {
      tz_data.initializeTimeZones();
      await _local.initialize(
        settings: const InitializationSettings(android: AndroidInitializationSettings('@mipmap/ic_launcher')),
        onDidReceiveNotificationResponse: (response) => _open(response.payload),
      );
      final android = _local.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
      await android?.createNotificationChannel(_patrolChannel);
      await android?.createNotificationChannel(_reportChannel);
      final launch = await _local.getNotificationAppLaunchDetails();
      if (launch?.didNotificationLaunchApp ?? false) {
        _open(launch?.notificationResponse?.payload);
      }
      _localReady = true;
    } catch (error) {
      debugPrint('Notifikasi lokal tidak tersedia: $error');
    }
  }

  /// Firebase hanya aktif bila APK dibangun dengan konfigurasi Firebase (lihat tool/build_tenant.dart).
  Future<void> _initPush() async {
    if (!FirebaseConfig.isConfigured) {
      return;
    }
    try {
      await Firebase.initializeApp(
        options: const FirebaseOptions(
          apiKey: FirebaseConfig.apiKey,
          appId: FirebaseConfig.appId,
          messagingSenderId: FirebaseConfig.senderId,
          projectId: FirebaseConfig.projectId,
        ),
      );
      // Aplikasi terbuka: Firebase tidak menampilkan notifikasi sendiri, jadi ditampilkan lewat kanal lokal.
      FirebaseMessaging.onMessage.listen((message) {
        final notification = message.notification;
        if (notification != null) {
          unawaited(_showNow(notification.title ?? '', notification.body ?? '', routeFor(message.data)));
        }
      });
      FirebaseMessaging.onMessageOpenedApp.listen((message) => _open(routeFor(message.data)));
      final initial = await FirebaseMessaging.instance.getInitialMessage();
      if (initial != null) {
        _open(routeFor(initial.data));
      }
      _pushReady = true;
    } catch (error) {
      debugPrint('Firebase tidak tersedia: $error');
    }
  }

  /// Minta izin notifikasi (Android 13+). Aman dipanggil berkali-kali.
  Future<void> requestPermission() async {
    if (!_localReady) {
      return;
    }
    try {
      await _local
          .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
          ?.requestNotificationsPermission();
    } catch (error) {
      debugPrint('Izin notifikasi: $error');
    }
  }

  /// Token perangkat untuk dikirim ke server (`PUT me/device-token`). Null bila Firebase tidak aktif.
  Future<String?> deviceToken() async {
    if (!_pushReady) {
      return null;
    }
    try {
      // Token FCM biasa (bukan registrasi FID): server mengirim lewat `message.token` di FCM HTTP v1.
      // ignore: deprecated_member_use
      return await FirebaseMessaging.instance.getToken();
    } catch (error) {
      debugPrint('Token Firebase: $error');

      return null;
    }
  }

  Stream<String> get tokenRefresh =>
      // ignore: deprecated_member_use
      _pushReady ? FirebaseMessaging.instance.onTokenRefresh : const Stream.empty();

  /// Jadwalkan ulang pengingat patroli dari jadwal hari ini (menghapus jadwal lama lebih dulu).
  Future<void> syncPatrol(PatrolToday today) async {
    if (!_localReady) {
      return;
    }
    try {
      await cancelPatrol();
      final android = _local.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
      final exact = await android?.canScheduleExactNotifications() ?? false;
      for (final reminder in patrolReminders(today, DateTime.now().toUtc())) {
        await _local.zonedSchedule(
          id: reminder.id,
          title: reminder.title,
          body: reminder.body,
          scheduledDate: tz.TZDateTime.from(reminder.at, tz.UTC),
          notificationDetails: NotificationDetails(
            android: AndroidNotificationDetails(
              _patrolChannel.id,
              _patrolChannel.name,
              channelDescription: _patrolChannel.description,
              importance: Importance.high,
              priority: Priority.high,
              category: AndroidNotificationCategory.reminder,
            ),
          ),
          androidScheduleMode: exact ? AndroidScheduleMode.exactAllowWhileIdle : AndroidScheduleMode.inexactAllowWhileIdle,
          payload: '/patrol/scan',
        );
      }
    } catch (error) {
      debugPrint('Pengingat patroli gagal dijadwalkan: $error');
    }
  }

  Future<void> cancelPatrol() async {
    if (!_localReady) {
      return;
    }
    try {
      final pending = await _local.pendingNotificationRequests();
      for (final request in pending) {
        if (request.id >= patrolIdBase && request.id < _patrolIdEnd) {
          await _local.cancel(id: request.id);
        }
      }
    } catch (error) {
      debugPrint('Pengingat patroli gagal dihapus: $error');
    }
  }

  Future<void> _showNow(String title, String body, String? route) async {
    if (!_localReady) {
      return;
    }
    await _local.show(
      id: DateTime.now().millisecondsSinceEpoch.remainder(1 << 30),
      title: title,
      body: body,
      notificationDetails: NotificationDetails(
        android: AndroidNotificationDetails(
          _reportChannel.id,
          _reportChannel.name,
          channelDescription: _reportChannel.description,
          importance: Importance.high,
          priority: Priority.high,
        ),
      ),
      payload: route,
    );
  }

  void _open(String? route) {
    if (route != null && route.startsWith('/')) {
      pendingRoute.value = route;
    }
  }

  /// Rute aplikasi dari data notifikasi server (laporan, pengajuan, slip gaji).
  static String routeFor(Map<String, dynamic> data) {
    final reportId = data['report_id']?.toString();
    if (reportId != null && reportId.isNotEmpty) {
      return '/reports/$reportId';
    }
    final requestType = data['request_type']?.toString();
    final requestId = data['request_id']?.toString();
    if (requestType != null && requestId != null) {
      return '/approvals/$requestType/$requestId';
    }

    return switch (data['kind']) {
      'payslip_released' => '/payslips',
      'asset_assigned' => '/assets',
      _ => '/notifications',
    };
  }
}
