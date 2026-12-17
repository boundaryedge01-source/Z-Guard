import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../api_client.dart';
import '../models.dart';
import '../theme.dart';

/// Gambar dari API yang butuh token (foto selfie, foto profil).
class AuthImage extends ConsumerWidget {
  const AuthImage(this.url, {super.key, this.width, this.height, this.fit = BoxFit.cover});

  final String url;
  final double? width;
  final double? height;
  final BoxFit fit;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final token = ref.watch(authTokenProvider);

    return Image.network(
      url,
      width: width,
      height: height,
      fit: fit,
      headers: {if (token != null) 'Authorization': 'Bearer $token'},
      errorBuilder: (context, error, stackTrace) => Container(
        width: width,
        height: height,
        color: ZColors.border,
        alignment: Alignment.center,
        child: const Icon(Icons.broken_image_outlined, color: ZColors.muted),
      ),
    );
  }
}

class StatusChip extends StatelessWidget {
  const StatusChip(this.status, {super.key, this.label});

  final AttendanceStatus status;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final color = ZColors.forStatus(status);

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(4),
      ),
      child: Text(
        label ?? status.label,
        style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600),
      ),
    );
  }
}

/// Garis pendek warna utama di atas judul: motif identitas yang sama dengan web admin dan dokumen.
class MotifBar extends StatelessWidget {
  const MotifBar({super.key});

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.centerLeft,
      child: Container(width: 40, height: 3, color: ZColors.primary),
    );
  }
}

/// Judul bagian di dalam halaman (tanpa huruf kapital semua).
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key, this.trailing});

  final String text;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        children: [
          Expanded(
            child: Text(text, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: ZColors.text)),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

/// Tampilan error dengan tombol coba lagi.
class ErrorView extends StatelessWidget {
  const ErrorView({super.key, required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.cloud_off_outlined, size: 40, color: ZColors.muted),
            const SizedBox(height: 12),
            Text(
              error is ApiException ? (error as ApiException).message : 'Data gagal dimuat. Periksa koneksi internet, lalu coba lagi.',
              textAlign: TextAlign.center,
              style: const TextStyle(color: ZColors.text),
            ),
            const SizedBox(height: 12),
            OutlinedButton(
              style: OutlinedButton.styleFrom(minimumSize: const Size(140, 44)),
              onPressed: onRetry,
              child: const Text('Coba lagi'),
            ),
          ],
        ),
      ),
    );
  }
}

class Avatar extends StatelessWidget {
  const Avatar({super.key, required this.name, this.photoUrl, this.radius = 24});

  final String name;
  final String? photoUrl;
  final double radius;

  String get _initials {
    final words = name.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty).take(2);

    return words.map((w) => w[0].toUpperCase()).join();
  }

  @override
  Widget build(BuildContext context) {
    final url = photoUrl;

    return CircleAvatar(
      radius: radius,
      backgroundColor: ZColors.primaryLight,
      child: url == null
          ? Text(_initials, style: TextStyle(color: ZColors.primaryDark, fontWeight: FontWeight.w700, fontSize: radius * 0.7))
          : ClipOval(child: AuthImage(url, width: radius * 2, height: radius * 2)),
    );
  }
}
