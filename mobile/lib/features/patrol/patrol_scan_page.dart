import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../attendance/camera_page.dart';
import '../attendance/location_service.dart';
import '../home/home_repository.dart';
import '../requests/request_widgets.dart';
import 'patrol_models.dart';
import 'patrol_repository.dart';
import 'qr_scanner_page.dart';

/// Alur pindai satu titik: QR → nama titik tampil → foto + catatan (+ kejanggalan) → kirim.
/// GPS dan jam diisi otomatis.
class PatrolScanPage extends ConsumerStatefulWidget {
  const PatrolScanPage({super.key});

  @override
  ConsumerState<PatrolScanPage> createState() => _PatrolScanPageState();
}

class _PatrolScanPageState extends ConsumerState<PatrolScanPage> {
  String? _code;
  PatrolCheck? _check;
  String? _checkError;
  bool _checking = false;

  LocationFix? _location;
  String? _locationError;
  bool _canOpenSettings = false;
  bool _locating = false;

  String? _photoPath;
  final _note = TextEditingController();
  bool _anomaly = false;
  bool _showErrors = false;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    _locate();
    WidgetsBinding.instance.addPostFrameCallback((_) => _scan());
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _locate() async {
    setState(() {
      _locating = true;
      _locationError = null;
    });
    try {
      final fix = await ref.read(locationServiceProvider).current();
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

  Future<void> _scan() async {
    final code = await Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => const QrScannerPage()));
    if (!mounted) {
      return;
    }
    if (code == null) {
      // Batal memindai sebelum ada QR: kembali ke beranda.
      if (_code == null) {
        Navigator.of(context).pop();
      }
      return;
    }
    setState(() {
      _code = code;
      _check = null;
      _checkError = null;
      _checking = true;
      _photoPath = null;
      _note.clear();
      _anomaly = false;
      _showErrors = false;
    });
    try {
      final check = await ref.read(patrolRepositoryProvider).check(code);
      if (mounted) {
        setState(() => _check = check);
      }
    } on ApiException catch (error) {
      if (mounted) {
        setState(() => _checkError = error.message);
      }
    } finally {
      if (mounted) {
        setState(() => _checking = false);
      }
    }
  }

  Future<void> _takePhoto() async {
    final path = await Navigator.of(context).push<String>(
      MaterialPageRoute(
        builder: (_) => CameraPage(
          title: 'Foto ${_check?.checkpointName ?? 'titik patroli'}',
          selfie: false,
          hint: _anomaly ? 'Foto kejanggalan yang Anda temukan' : 'Foto kondisi di titik ini',
        ),
      ),
    );
    if (path != null && mounted) {
      setState(() => _photoPath = path);
    }
  }

  String? get _noteError => _showErrors && _anomaly && _note.text.trim().isEmpty ? 'Jelaskan kejanggalan yang Anda lihat.' : null;

  Future<void> _submit() async {
    setState(() => _showErrors = true);
    final location = _location;
    final photo = _photoPath;
    final code = _code;
    if (location == null || photo == null || code == null || _noteError != null) {
      return;
    }
    setState(() => _submitting = true);
    try {
      final result = await ref.read(patrolRepositoryProvider).scan(
            PatrolScanSubmission(
              code: code,
              latitude: location.latitude,
              longitude: location.longitude,
              isMockLocation: location.isMocked,
              photoPath: photo,
              note: _note.text.trim().isEmpty ? null : _note.text.trim(),
              isAnomaly: _anomaly,
            ),
          );
      ref
        ..invalidate(patrolTodayProvider)
        ..invalidate(homeProvider);
      if (!mounted) {
        return;
      }
      final next = await _showDone(result);
      if (!mounted) {
        return;
      }
      if (next) {
        await _scan();
      } else {
        Navigator.of(context).pop(true);
      }
    } on ApiException catch (error) {
      if (mounted) {
        await showDialog<void>(
          context: context,
          builder: (context) => AlertDialog(
            icon: const Icon(Icons.error_rounded, color: ZColors.danger, size: 48),
            title: const Text('Belum tercatat'),
            content: Text(error.message, textAlign: TextAlign.center),
            actions: [
              FilledButton(
                style: FilledButton.styleFrom(minimumSize: const Size(120, 44)),
                onPressed: () => Navigator.pop(context),
                child: const Text('Tutup'),
              ),
            ],
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _submitting = false);
      }
    }
  }

  /// true = lanjut pindai titik berikutnya.
  Future<bool> _showDone(PatrolScanResult result) async {
    final round = result.round;
    final more = round.remaining > 0;

    final next = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (context) => AlertDialog(
        icon: Icon(
          _anomaly ? Icons.report_rounded : Icons.check_circle_rounded,
          color: _anomaly ? ZColors.warning : ZColors.success,
          size: 56,
        ),
        title: Text(_anomaly ? 'Kejanggalan terkirim' : 'Titik tercatat'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(result.message, textAlign: TextAlign.center),
            const SizedBox(height: 12),
            Text(
              more ? 'Sisa ${round.remaining} titik di ronde ${round.roundNo}.' : 'Ronde ${round.roundNo} selesai.',
              textAlign: TextAlign.center,
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
          ],
        ),
        actions: [
          if (more) TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Nanti')),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(120, 44)),
            onPressed: () => Navigator.pop(context, more),
            child: Text(more ? 'Pindai titik berikutnya' : 'Selesai'),
          ),
        ],
      ),
    );

    return next ?? false;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Patroli')),
      body: _code == null
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                _checkpointCard(),
                if (_check != null) ...[
                  const SizedBox(height: 12),
                  _locationCard(),
                  const SizedBox(height: 12),
                  _photoCard(),
                  const SizedBox(height: 12),
                  _noteCard(),
                  const SizedBox(height: 24),
                  FilledButton.icon(
                    onPressed: _submitting || _location == null ? null : _submit,
                    icon: _submitting
                        ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : Icon(_anomaly ? Icons.report_rounded : Icons.send_rounded),
                    label: Text(_submitting ? 'Mengirim...' : (_anomaly ? 'Kirim ke atasan' : 'Kirim')),
                    style: _anomaly ? FilledButton.styleFrom(backgroundColor: ZColors.danger) : null,
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Jam pindai dicatat menurut jam server.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: ZColors.muted, fontSize: 12),
                  ),
                ],
              ],
            ),
    );
  }

  Widget _checkpointCard() {
    if (_checking) {
      return const Card(
        child: Padding(
          padding: EdgeInsets.all(16),
          child: Row(
            children: [
              SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)),
              SizedBox(width: 12),
              Text('Memeriksa QR...'),
            ],
          ),
        ),
      );
    }
    if (_checkError != null) {
      return Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Icon(Icons.qr_code_2_rounded, size: 40, color: ZColors.danger),
              const SizedBox(height: 8),
              Text(_checkError!, textAlign: TextAlign.center, style: const TextStyle(color: ZColors.text)),
              const SizedBox(height: 16),
              FilledButton.icon(
                onPressed: _scan,
                icon: const Icon(Icons.qr_code_scanner_rounded),
                label: const Text('Pindai ulang'),
              ),
            ],
          ),
        ),
      );
    }
    final check = _check!;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(color: ZColors.primaryLight, borderRadius: BorderRadius.circular(ZRadius.card)),
              child: Icon(Icons.location_on_rounded, color: ZColors.primary),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(check.checkpointName, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: ZColors.text)),
                  const SizedBox(height: 2),
                  Text(
                    'Ronde ${check.roundNo} dari ${check.roundsTotal} · '
                    '${check.scansCount}/${check.checkpointsTotal} titik · sampai ${Fmt.time(check.windowEnd)}',
                    style: const TextStyle(color: ZColors.muted, fontSize: 13),
                  ),
                ],
              ),
            ),
            IconButton(tooltip: 'Pindai QR lain', onPressed: _scan, icon: const Icon(Icons.qr_code_scanner_rounded)),
          ],
        ),
      ),
    );
  }

  Widget _locationCard() {
    final Widget body;
    if (_locating && _location == null) {
      body = const Row(
        children: [
          SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)),
          SizedBox(width: 12),
          Text('Mencari lokasi...'),
        ],
      );
    } else if (_locationError != null) {
      body = Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(_locationError!, style: const TextStyle(color: ZColors.danger)),
          Row(
            children: [
              TextButton(onPressed: _locate, child: const Text('Coba lagi')),
              if (_canOpenSettings)
                TextButton(
                  onPressed: () => ref.read(locationServiceProvider).openSettings(),
                  child: const Text('Buka pengaturan'),
                ),
            ],
          ),
        ],
      );
    } else {
      final fix = _location!;
      body = fix.isMocked
          ? const InfoBanner(
              text: 'Terdeteksi lokasi palsu (fake GPS). Matikan aplikasi pengubah lokasi, pindaian akan ditolak.',
              color: ZColors.danger,
              icon: Icons.gpp_bad_outlined,
            )
          : Row(
              children: [
                const Icon(Icons.my_location_rounded, size: 18, color: ZColors.success),
                const SizedBox(width: 8),
                Expanded(child: Text('Lokasi terkunci, akurasi ± ${Fmt.distance(fix.accuracyM)}')),
                IconButton(tooltip: 'Perbarui lokasi', onPressed: _locating ? null : _locate, icon: const Icon(Icons.refresh_rounded)),
              ],
            );
    }

    return Card(child: Padding(padding: const EdgeInsets.fromLTRB(16, 8, 8, 8), child: body));
  }

  Widget _photoCard() {
    final photo = _photoPath;
    final missing = _showErrors && photo == null;

    return Card(
      clipBehavior: Clip.antiAlias,
      child: photo == null
          ? InkWell(
              onTap: _takePhoto,
              child: Container(
                height: 150,
                alignment: Alignment.center,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.photo_camera_outlined, size: 36, color: missing ? ZColors.danger : ZColors.primary),
                    const SizedBox(height: 8),
                    Text(
                      missing ? 'Foto wajib diambil' : 'Ambil foto titik ini',
                      style: TextStyle(fontWeight: FontWeight.w600, color: missing ? ZColors.danger : ZColors.text),
                    ),
                    const SizedBox(height: 2),
                    const Text('Langsung dari kamera, tidak bisa dari galeri', style: TextStyle(color: ZColors.muted, fontSize: 12)),
                  ],
                ),
              ),
            )
          : Stack(
              children: [
                Image.file(File(photo), height: 220, width: double.infinity, fit: BoxFit.cover),
                Positioned(
                  right: 8,
                  bottom: 8,
                  child: FilledButton.tonalIcon(
                    onPressed: _takePhoto,
                    icon: const Icon(Icons.refresh_rounded, size: 18),
                    label: const Text('Ulangi foto'),
                  ),
                ),
              ],
            ),
    );
  }

  Widget _noteCard() {
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              value: _anomaly,
              activeThumbColor: ZColors.danger,
              title: const Text('Ada kejanggalan?', style: TextStyle(fontWeight: FontWeight.w600)),
              subtitle: const Text('Mis. jejak kaki, pintu terbuka, orang asing'),
              onChanged: (value) => setState(() => _anomaly = value),
            ),
            if (_anomaly) ...[
              const InfoBanner(
                text: 'Laporan kejanggalan langsung masuk ke aplikasi atasan. Atasan akan memberi perintah, '
                    'lalu Anda melapor balik dari menu Laporan.',
                color: ZColors.danger,
                icon: Icons.report_outlined,
              ),
              const SizedBox(height: 12),
            ],
            TextField(
              key: const Key('patrol_note'),
              controller: _note,
              maxLines: 3,
              maxLength: 1000,
              textCapitalization: TextCapitalization.sentences,
              onChanged: (_) => setState(() {}),
              decoration: InputDecoration(
                labelText: _anomaly ? 'Jelaskan kejanggalannya' : 'Catatan (boleh kosong)',
                hintText: _anomaly ? 'Mis. ada jejak kaki sepatu di sisi tembok timur' : 'Mis. aman, lampu menyala',
                alignLabelWithHint: true,
                errorText: _noteError,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
