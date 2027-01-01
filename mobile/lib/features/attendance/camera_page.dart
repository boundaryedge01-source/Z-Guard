import 'dart:io';

import 'package:camera/camera.dart';
import 'package:material_ui/material_ui.dart';

/// Kamera untuk selfie (depan) atau bukti patroli (belakang). Mengembalikan path file foto lewat `Navigator.pop`.
class CameraPage extends StatefulWidget {
  const CameraPage({super.key, this.title = 'Foto Selfie', this.selfie = true, this.hint});

  final String title;

  /// true: kamera depan + bingkai wajah. false: kamera belakang untuk memotret lokasi.
  final bool selfie;

  /// Petunjuk di bawah pratinjau, mis. "Foto kondisi di titik ini".
  final String? hint;

  @override
  State<CameraPage> createState() => _CameraPageState();
}

class _CameraPageState extends State<CameraPage> with WidgetsBindingObserver {
  CameraController? _controller;
  String? _error;
  XFile? _captured;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _initialize();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller?.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final controller = _controller;
    if (controller == null || !controller.value.isInitialized) {
      return;
    }
    if (state == AppLifecycleState.inactive) {
      controller.dispose();
      _controller = null;
    } else if (state == AppLifecycleState.resumed) {
      _initialize();
    }
  }

  Future<void> _initialize() async {
    try {
      final cameras = await availableCameras();
      if (cameras.isEmpty) {
        setState(() => _error = 'Kamera tidak ditemukan di perangkat ini.');
        return;
      }
      final wanted = widget.selfie ? CameraLensDirection.front : CameraLensDirection.back;
      final camera = cameras.firstWhere(
        (camera) => camera.lensDirection == wanted,
        orElse: () => cameras.first,
      );
      final controller = CameraController(
        camera,
        ResolutionPreset.high,
        enableAudio: false,
        imageFormatGroup: ImageFormatGroup.jpeg,
      );
      await controller.initialize();
      if (!mounted) {
        await controller.dispose();
        return;
      }
      setState(() {
        _controller = controller;
        _error = null;
      });
    } on CameraException catch (error) {
      setState(() => _error = error.code == 'CameraAccessDenied'
          ? 'Izin kamera ditolak. Izinkan akses kamera di pengaturan aplikasi.'
          : 'Kamera tidak bisa dibuka (${error.description ?? error.code}).');
    }
  }

  Future<void> _capture() async {
    final controller = _controller;
    if (controller == null || _busy) {
      return;
    }
    setState(() => _busy = true);
    try {
      final file = await controller.takePicture();
      setState(() => _captured = file);
    } on CameraException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Gagal mengambil foto: ${error.description}')));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
        title: Text(widget.title, style: const TextStyle(color: Colors.white)),
      ),
      body: SafeArea(child: _buildBody()),
    );
  }

  Widget _buildBody() {
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text(_error!, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white)),
        ),
      );
    }

    final captured = _captured;
    if (captured != null) {
      return Column(
        children: [
          Expanded(child: Image.file(File(captured.path), fit: BoxFit.contain)),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white54)),
                    onPressed: () => setState(() => _captured = null),
                    child: const Text('Ulangi'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    onPressed: () => Navigator.of(context).pop(captured.path),
                    child: const Text('Gunakan foto'),
                  ),
                ),
              ],
            ),
          ),
        ],
      );
    }

    final controller = _controller;
    if (controller == null || !controller.value.isInitialized) {
      return const Center(child: CircularProgressIndicator(color: Colors.white));
    }

    return Column(
      children: [
        Expanded(
          child: Stack(
            alignment: Alignment.center,
            children: [
              Center(child: CameraPreview(controller)),
              if (widget.selfie)
                IgnorePointer(
                  child: Container(
                    width: 240,
                    height: 320,
                    decoration: BoxDecoration(
                      border: Border.all(color: Colors.white70, width: 2),
                      borderRadius: const BorderRadius.all(Radius.elliptical(240, 320)),
                    ),
                  ),
                ),
              Positioned(
                bottom: 16,
                left: 16,
                right: 16,
                child: Text(
                  widget.hint ?? (widget.selfie ? 'Posisikan wajah di dalam bingkai' : 'Arahkan kamera ke lokasi'),
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.white),
                ),
              ),
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 20),
          child: Semantics(
            button: true,
            label: 'Ambil foto',
            child: GestureDetector(
              onTap: _capture,
              child: Container(
                width: 72,
                height: 72,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  border: Border.all(color: Colors.white, width: 4),
                ),
                padding: const EdgeInsets.all(4),
                child: DecoratedBox(
                  decoration: BoxDecoration(shape: BoxShape.circle, color: _busy ? Colors.white38 : Colors.white),
                ),
              ),
            ),
          ),
        ),
      ],
    );
  }
}
