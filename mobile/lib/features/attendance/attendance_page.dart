import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../auth/auth_controller.dart';
import '../home/home_repository.dart';
import 'attendance_repository.dart';
import 'camera_page.dart';
import 'location_service.dart';

/// Alur absen: cek lokasi → pilih shift (masuk) → selfie → kirim.
class AttendancePage extends ConsumerStatefulWidget {
  const AttendancePage({super.key, required this.type});

  final AttendanceType type;

  @override
  ConsumerState<AttendancePage> createState() => _AttendancePageState();
}

class _AttendancePageState extends ConsumerState<AttendancePage> {
  TodayShifts? _shifts;
  String? _shiftError;
  int? _shiftId;

  LocationFix? _location;
  String? _locationError;
  bool _canOpenSettings = false;
  bool _locating = false;

  String? _photoPath;
  bool _submitting = false;

  bool get _isCheckIn => widget.type == AttendanceType.checkIn;

  @override
  void initState() {
    super.initState();
    _locate();
    if (_isCheckIn) {
      _loadShifts();
    }
  }

  Future<void> _loadShifts() async {
    setState(() => _shiftError = null);
    try {
      final shifts = await ref.read(attendanceRepositoryProvider).todayShifts();
      if (!mounted) {
        return;
      }
      setState(() {
        _shifts = shifts;
        _shiftId = shifts.suggestedShiftId ?? (shifts.shifts.length == 1 ? shifts.shifts.first.id : null);
      });
    } on ApiException catch (error) {
      if (mounted) {
        setState(() => _shiftError = error.message);
      }
    }
  }

  Future<void> _locate() async {
    setState(() {
      _locating = true;
      _locationError = null;
    });
    final service = ref.read(locationServiceProvider);
    try {
      final fix = await service.current();
      if (mounted) {
        setState(() => _location = fix);
      }
    } on LocationException catch (error) {
      if (mounted) {
        setState(() {
          _locationError = error.message;
          _canOpenSettings = error.canOpenSettings;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() => _locationError = 'Lokasi belum didapat. Pastikan GPS aktif lalu coba lagi.');
      }
    } finally {
      if (mounted) {
        setState(() => _locating = false);
      }
    }
  }

  Future<void> _takePhoto() async {
    final path = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => CameraPage(title: widget.type.label)),
    );
    if (path != null && mounted) {
      setState(() => _photoPath = path);
    }
  }

  bool get _canSubmit =>
      !_submitting && _location != null && _photoPath != null && (!_isCheckIn || _shiftId != null);

  Future<void> _submit() async {
    final location = _location;
    final photo = _photoPath;
    if (location == null || photo == null) {
      return;
    }
    setState(() => _submitting = true);
    try {
      final result = await ref.read(attendanceRepositoryProvider).submit(
            AttendanceSubmission(
              type: widget.type,
              shiftId: _isCheckIn ? _shiftId : null,
              latitude: location.latitude,
              longitude: location.longitude,
              isMockLocation: location.isMocked,
              photoPath: photo,
            ),
          );
      ref.invalidate(homeProvider);
      if (!mounted) {
        return;
      }
      await _showResult(success: true, message: result.message, attendance: result.attendance);
      if (mounted) {
        Navigator.of(context).pop(true);
      }
    } on ApiException catch (error) {
      if (mounted) {
        await _showResult(success: false, message: error.message);
      }
    } finally {
      if (mounted) {
        setState(() => _submitting = false);
      }
    }
  }

  Future<void> _showResult({required bool success, required String message, Attendance? attendance}) {
    final time = _isCheckIn ? attendance?.checkInAt : attendance?.checkOutAt;

    return showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        icon: Icon(
          success ? Icons.check_circle_rounded : Icons.error_rounded,
          color: success ? ZColors.success : ZColors.danger,
          size: 56,
        ),
        title: Text(success ? '${widget.type.label} berhasil' : '${widget.type.label} gagal'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (time != null)
              Text(Fmt.time(time), style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w700)),
            if (attendance != null && attendance.lateMinutes > 0 && _isCheckIn)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  'Terlambat ${Fmt.minutes(attendance.lateMinutes)}',
                  style: const TextStyle(color: ZColors.danger, fontWeight: FontWeight.w600),
                ),
              ),
            const SizedBox(height: 8),
            Text(message, textAlign: TextAlign.center),
          ],
        ),
        actions: [
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(120, 44)),
            onPressed: () => Navigator.of(context).pop(),
            child: Text(success ? 'Selesai' : 'Tutup'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final area = ref.watch(authControllerProvider).value?.profile?.area;

    return Scaffold(
      appBar: AppBar(title: Text(widget.type.label)),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        children: [
          _LocationCard(
            area: area,
            location: _location,
            error: _locationError,
            locating: _locating,
            canOpenSettings: _canOpenSettings,
            onRetry: _locate,
            onOpenSettings: () => ref.read(locationServiceProvider).openSettings(),
          ),
          if (_isCheckIn) ...[
            const SizedBox(height: 12),
            _ShiftCard(
              shifts: _shifts,
              error: _shiftError,
              selectedId: _shiftId,
              onChanged: (id) => setState(() => _shiftId = id),
              onRetry: _loadShifts,
            ),
          ],
          const SizedBox(height: 12),
          _PhotoCard(photoPath: _photoPath, onTake: _takePhoto),
          const SizedBox(height: 24),
          FilledButton.icon(
            onPressed: _canSubmit ? _submit : null,
            icon: _submitting
                ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                : Icon(_isCheckIn ? Icons.login_rounded : Icons.logout_rounded),
            label: Text(_submitting ? 'Mengirim...' : 'Kirim ${widget.type.label}'),
          ),
          const SizedBox(height: 8),
          const Text(
            'Jam absen dicatat menurut jam server, bukan jam HP.',
            textAlign: TextAlign.center,
            style: TextStyle(color: ZColors.muted, fontSize: 12),
          ),
        ],
      ),
    );
  }
}

class _SectionCard extends StatelessWidget {
  const _SectionCard({required this.icon, required this.title, required this.child, this.trailing});

  final IconData icon;
  final String title;
  final Widget child;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(icon, size: 20, color: ZColors.primary),
                const SizedBox(width: 8),
                Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w600))),
                ?trailing,
              ],
            ),
            const SizedBox(height: 12),
            child,
          ],
        ),
      ),
    );
  }
}

class _LocationCard extends ConsumerWidget {
  const _LocationCard({
    required this.area,
    required this.location,
    required this.error,
    required this.locating,
    required this.canOpenSettings,
    required this.onRetry,
    required this.onOpenSettings,
  });

  final AreaInfo? area;
  final LocationFix? location;
  final String? error;
  final bool locating;
  final bool canOpenSettings;
  final VoidCallback onRetry;
  final VoidCallback onOpenSettings;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final refresh = IconButton(
      tooltip: 'Perbarui lokasi',
      onPressed: locating ? null : onRetry,
      icon: const Icon(Icons.my_location_rounded),
    );

    Widget body;
    if (locating && location == null) {
      body = const Row(
        children: [
          SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)),
          SizedBox(width: 12),
          Text('Mencari lokasi Anda...'),
        ],
      );
    } else if (error != null) {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(error!, style: const TextStyle(color: ZColors.danger)),
          if (canOpenSettings)
            TextButton(onPressed: onOpenSettings, child: const Text('Buka pengaturan')),
        ],
      );
    } else {
      final fix = location!;
      final children = <Widget>[
        Text('Area: ${area?.name ?? '-'}', style: const TextStyle(fontWeight: FontWeight.w500)),
        const SizedBox(height: 4),
        Text('Akurasi GPS ± ${Fmt.distance(fix.accuracyM)}', style: const TextStyle(color: ZColors.muted)),
      ];

      if (fix.isMocked) {
        children.add(const _Banner(
          color: ZColors.danger,
          text: 'Terdeteksi lokasi palsu (fake GPS). Matikan aplikasi pengubah lokasi, absensi akan ditolak.',
        ));
      } else if (area != null && area!.hasLocation && area!.radiusM != null) {
        final distance = ref
            .read(locationServiceProvider)
            .distanceMeters(fix.latitude, fix.longitude, area!.latitude!, area!.longitude!);
        final inside = distance <= area!.radiusM!;
        children.add(_Banner(
          color: inside ? ZColors.success : ZColors.warning,
          text: inside
              ? 'Anda berada di area absensi (± ${Fmt.distance(distance)} dari titik).'
              : 'Perkiraan ${Fmt.distance(distance)} dari titik area (maks. ${area!.radiusM} m). '
                  'Mendekatlah ke lokasi lalu perbarui lokasi.',
        ));
      }

      body = Column(crossAxisAlignment: CrossAxisAlignment.start, children: children);
    }

    return _SectionCard(icon: Icons.place_rounded, title: 'Lokasi', trailing: refresh, child: body);
  }
}

class _Banner extends StatelessWidget {
  const _Banner({required this.color, required this.text});

  final Color color;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(top: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(ZRadius.control),
        border: Border.all(color: color.withValues(alpha: 0.3)),
      ),
      child: Text(text, style: TextStyle(color: color, fontWeight: FontWeight.w500)),
    );
  }
}

class _ShiftCard extends StatelessWidget {
  const _ShiftCard({
    required this.shifts,
    required this.error,
    required this.selectedId,
    required this.onChanged,
    required this.onRetry,
  });

  final TodayShifts? shifts;
  final String? error;
  final int? selectedId;
  final ValueChanged<int?> onChanged;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    Widget body;
    if (error != null) {
      body = Row(
        children: [
          Expanded(child: Text(error!, style: const TextStyle(color: ZColors.danger))),
          TextButton(onPressed: onRetry, child: const Text('Coba lagi')),
        ],
      );
    } else if (shifts == null) {
      body = const LinearProgressIndicator();
    } else if (shifts!.shifts.isEmpty) {
      body = const Text('Belum ada shift untuk area Anda. Hubungi admin.');
    } else {
      body = DropdownButtonFormField<int>(
        initialValue: selectedId,
        isExpanded: true,
        hint: const Text('Pilih shift'),
        items: [
          for (final shift in shifts!.shifts)
            DropdownMenuItem(value: shift.id, child: Text('${shift.name}  (${shift.hours})')),
        ],
        onChanged: onChanged,
      );
    }

    return _SectionCard(icon: Icons.schedule_rounded, title: 'Shift', child: body);
  }
}

class _PhotoCard extends StatelessWidget {
  const _PhotoCard({required this.photoPath, required this.onTake});

  final String? photoPath;
  final VoidCallback onTake;

  @override
  Widget build(BuildContext context) {
    final path = photoPath;

    return _SectionCard(
      icon: Icons.photo_camera_front_rounded,
      title: 'Foto selfie',
      child: path == null
          ? OutlinedButton.icon(
              onPressed: onTake,
              icon: const Icon(Icons.camera_alt_rounded),
              label: const Text('Ambil foto selfie'),
            )
          : Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(ZRadius.card),
                  child: Image.file(File(path), width: 96, height: 128, fit: BoxFit.cover),
                ),
                const SizedBox(width: 16),
                TextButton.icon(
                  onPressed: onTake,
                  icon: const Icon(Icons.refresh_rounded),
                  label: const Text('Ulangi foto'),
                ),
              ],
            ),
    );
  }
}
