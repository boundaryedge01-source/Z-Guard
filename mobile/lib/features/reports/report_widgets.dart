import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../requests/request_models.dart';
import 'report_models.dart';

/// Foto opsional untuk laporan atau balasan: kamera atau galeri, maksimal 4 MB.
class ReportPhotoField extends StatelessWidget {
  const ReportPhotoField({super.key, required this.value, required this.onChanged, this.compact = false});

  static const maxBytes = 4 * 1024 * 1024;

  final PickedAttachment? value;
  final ValueChanged<PickedAttachment?> onChanged;

  /// Versi kecil (ikon saja) untuk kolom balasan.
  final bool compact;

  static Future<PickedAttachment?> pick(BuildContext context, ImageSource source) async {
    final messenger = ScaffoldMessenger.of(context);
    final image = await ImagePicker().pickImage(source: source, maxWidth: 1920, imageQuality: 80);
    if (image == null) {
      return null;
    }
    final picked = PickedAttachment(name: image.name, bytes: await image.readAsBytes());
    if (picked.bytes.length > maxBytes) {
      messenger.showSnackBar(const SnackBar(content: Text('Ukuran foto maksimal 4 MB.')));
      return null;
    }

    return picked;
  }

  @override
  Widget build(BuildContext context) {
    final picked = value;
    if (picked != null) {
      return Row(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(ZRadius.control),
            child: Image.memory(picked.bytes, width: compact ? 44 : 64, height: compact ? 44 : 64, fit: BoxFit.cover),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              'Foto terlampir (${(picked.bytes.length / 1024).ceil()} KB)',
              style: const TextStyle(color: ZColors.muted),
            ),
          ),
          IconButton(tooltip: 'Hapus foto', onPressed: () => onChanged(null), icon: const Icon(Icons.close_rounded)),
        ],
      );
    }

    Future<void> choose(ImageSource source) async {
      final photo = await pick(context, source);
      if (photo != null) {
        onChanged(photo);
      }
    }

    return Row(
      children: [
        Expanded(
          child: OutlinedButton.icon(
            style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
            onPressed: () => choose(ImageSource.camera),
            icon: const Icon(Icons.photo_camera_outlined, size: 18),
            label: const Text('Kamera'),
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: OutlinedButton.icon(
            style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
            onPressed: () => choose(ImageSource.gallery),
            icon: const Icon(Icons.photo_library_outlined, size: 18),
            label: const Text('Galeri'),
          ),
        ),
      ],
    );
  }
}

/// Label kecil berwarna (jenis laporan, status).
class ReportTag extends StatelessWidget {
  const ReportTag(this.text, {super.key, required this.color, this.icon});

  final String text;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(4)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[Icon(icon, size: 14, color: color), const SizedBox(width: 4)],
          Text(text, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }
}

/// Baris laporan di daftar.
class ReportCard extends StatelessWidget {
  const ReportCard({super.key, required this.report, required this.onTap});

  final PostReport report;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final created = report.createdAt;

    return Card(
      margin: EdgeInsets.zero,
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  ReportTag(
                    report.kind.label,
                    color: report.isFinding ? ZColors.danger : ZColors.primary,
                    icon: report.isFinding ? Icons.report_outlined : Icons.campaign_outlined,
                  ),
                  const SizedBox(width: 6),
                  ReportTag(report.statusLabel, color: report.status.color),
                  const Spacer(),
                  if (created != null)
                    Text(
                      '${Fmt.dayShort(created)} ${Fmt.time(created)}',
                      style: const TextStyle(color: ZColors.muted, fontSize: 12),
                    ),
                ],
              ),
              const SizedBox(height: 8),
              Text(report.title, style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text, fontSize: 15)),
              const SizedBox(height: 2),
              Text(report.body, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: ZColors.muted)),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: Text(
                      [
                        report.isMine ? 'Laporan Anda' : (report.reporterName ?? '-'),
                        if (report.area != null) report.area!,
                        if (!report.isFinding) report.audience.label,
                      ].join(' · '),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: ZColors.muted, fontSize: 12),
                    ),
                  ),
                  if (report.repliesCount > 0) ...[
                    const Icon(Icons.forum_outlined, size: 14, color: ZColors.muted),
                    const SizedBox(width: 4),
                    Text('${report.repliesCount}', style: const TextStyle(color: ZColors.muted, fontSize: 12)),
                  ],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
