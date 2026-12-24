import 'package:file_picker/file_picker.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import 'request_models.dart';

Color requestStatusColor(RequestStatus status) => switch (status) {
      RequestStatus.pending => ZColors.warning,
      RequestStatus.approved => ZColors.success,
      RequestStatus.rejected => ZColors.danger,
      RequestStatus.cancelled => ZColors.muted,
    };

Color stepStatusColor(String status) => switch (status) {
      'approved' => ZColors.success,
      'rejected' => ZColors.danger,
      'pending' => ZColors.warning,
      _ => ZColors.muted,
    };

class RequestStatusChip extends StatelessWidget {
  const RequestStatusChip(this.status, {super.key, this.label});

  final RequestStatus status;
  final String? label;

  @override
  Widget build(BuildContext context) {
    final color = requestStatusColor(status);

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(4)),
      child: Text(label ?? status.label, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }
}

/// Kartu ringkas pengajuan di daftar & inbox.
class RequestCard extends StatelessWidget {
  const RequestCard({super.key, required this.request, required this.onTap, this.showEmployee = false});

  final EmployeeRequest request;
  final VoidCallback onTap;
  final bool showEmployee;

  @override
  Widget build(BuildContext context) {
    final current = request.currentStep;

    return Card(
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
                  Expanded(
                    child: Text(
                      showEmployee ? request.employee.name : (request.leaveTypeName ?? request.typeLabel),
                      style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text),
                    ),
                  ),
                  RequestStatusChip(request.status, label: request.statusLabel),
                ],
              ),
              if (showEmployee) ...[
                const SizedBox(height: 2),
                Text(
                  [request.typeLabel, request.employee.department].whereType<String>().join(' · '),
                  style: const TextStyle(color: ZColors.muted, fontSize: 12),
                ),
              ],
              const SizedBox(height: 6),
              Text(request.summary, style: const TextStyle(color: ZColors.text)),
              const SizedBox(height: 6),
              Text(
                current != null
                    ? 'Menunggu: ${current.label}'
                    : 'Diajukan ${request.submittedAt == null ? '-' : Fmt.shortDate(request.submittedAt!)}',
                style: const TextStyle(color: ZColors.muted, fontSize: 12),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Urutan tahap persetujuan dengan status, pemberi keputusan, dan catatan.
class ApprovalTimeline extends StatelessWidget {
  const ApprovalTimeline({super.key, required this.steps});

  final List<ApprovalStepInfo> steps;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        for (final (index, step) in steps.indexed)
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(
                  width: 28,
                  child: Column(
                    children: [
                      Container(
                        width: 14,
                        height: 14,
                        margin: const EdgeInsets.only(top: 3),
                        decoration: BoxDecoration(color: stepStatusColor(step.status), shape: BoxShape.circle),
                      ),
                      if (index < steps.length - 1) Expanded(child: Container(width: 2, color: ZColors.border)),
                    ],
                  ),
                ),
                Expanded(
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: 16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(step.label, style: const TextStyle(fontWeight: FontWeight.w600)),
                            ),
                            Text(
                              step.statusLabel,
                              style: TextStyle(color: stepStatusColor(step.status), fontSize: 12, fontWeight: FontWeight.w600),
                            ),
                          ],
                        ),
                        if (step.actedBy != null)
                          Text(
                            '${step.actedBy}${step.isOverride ? ' (superadmin)' : ''}'
                            '${step.actedAt == null ? '' : ' · ${Fmt.shortDate(step.actedAt!)} ${Fmt.time(step.actedAt)}'}',
                            style: const TextStyle(color: ZColors.muted, fontSize: 12),
                          ),
                        if (step.note != null && step.note!.isNotEmpty) ...[
                          const SizedBox(height: 4),
                          Text('"${step.note}"', style: const TextStyle(fontStyle: FontStyle.italic)),
                        ],
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// Pilih lampiran: foto kamera, galeri, atau PDF (maksimal 4 MB: muat di batas server VPS maupun Vercel).
class AttachmentField extends StatelessWidget {
  const AttachmentField({
    super.key,
    required this.value,
    required this.onChanged,
    this.required = false,
    this.hasExisting = false,
    this.errorText,
  });

  static const maxBytes = 4 * 1024 * 1024;

  final PickedAttachment? value;
  final ValueChanged<PickedAttachment?> onChanged;
  final bool required;

  /// Pengajuan yang diubah sudah punya lampiran; kosong berarti tetap memakai yang lama.
  final bool hasExisting;
  final String? errorText;

  Future<void> _pick(BuildContext context, String source) async {
    final messenger = ScaffoldMessenger.of(context);
    PickedAttachment? picked;

    if (source == 'pdf') {
      final file = await FilePicker.pickFile(type: FileType.custom, allowedExtensions: ['pdf']);
      if (file != null) {
        picked = PickedAttachment(name: file.name, bytes: await file.readAsBytes());
      }
    } else {
      final image = await ImagePicker().pickImage(
        source: source == 'camera' ? ImageSource.camera : ImageSource.gallery,
        maxWidth: 1920,
        imageQuality: 80,
      );
      if (image != null) {
        picked = PickedAttachment(name: image.name, bytes: await image.readAsBytes());
      }
    }

    if (picked == null) {
      return;
    }
    if (picked.bytes.length > maxBytes) {
      messenger.showSnackBar(const SnackBar(content: Text('Ukuran lampiran maksimal 4 MB.')));
      return;
    }
    onChanged(picked);
  }

  @override
  Widget build(BuildContext context) {
    final picked = value;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Lampiran${required ? ' (wajib)' : ' (opsional)'}',
          style: const TextStyle(fontWeight: FontWeight.w600),
        ),
        const SizedBox(height: 6),
        if (picked != null)
          Card(
            margin: EdgeInsets.zero,
            child: ListTile(
              leading: Icon(picked.isPdf ? Icons.picture_as_pdf_outlined : Icons.image_outlined, color: ZColors.primary),
              title: Text(picked.name, maxLines: 1, overflow: TextOverflow.ellipsis),
              subtitle: Text('${(picked.bytes.length / 1024).ceil()} KB'),
              trailing: IconButton(
                tooltip: 'Hapus lampiran',
                onPressed: () => onChanged(null),
                icon: const Icon(Icons.close_rounded),
              ),
            ),
          )
        else ...[
          if (hasExisting)
            const Padding(
              padding: EdgeInsets.only(bottom: 6),
              child: Text('Lampiran sebelumnya tetap dipakai bila tidak diganti.', style: TextStyle(color: ZColors.muted)),
            ),
          Row(
            children: [
              for (final (index, (source, icon, label)) in const [
                ('camera', Icons.photo_camera_outlined, 'Kamera'),
                ('gallery', Icons.photo_library_outlined, 'Galeri'),
                ('pdf', Icons.picture_as_pdf_outlined, 'PDF'),
              ].indexed) ...[
                if (index > 0) const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size(0, 44),
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                    ),
                    onPressed: () => _pick(context, source),
                    icon: Icon(icon, size: 18),
                    label: Text(label),
                  ),
                ),
              ],
            ],
          ),
        ],
        if (errorText != null) ...[
          const SizedBox(height: 4),
          Text(errorText!, style: const TextStyle(color: ZColors.danger, fontSize: 12)),
        ],
      ],
    );
  }
}

/// Baris label-nilai di halaman detail.
class DetailRow extends StatelessWidget {
  const DetailRow(this.label, this.value, {super.key});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 120, child: Text(label, style: const TextStyle(color: ZColors.muted))),
          Expanded(child: Text(value, style: const TextStyle(fontWeight: FontWeight.w500))),
        ],
      ),
    );
  }
}

/// Kotak informasi kecil (saldo, peringatan).
class InfoBanner extends StatelessWidget {
  const InfoBanner({super.key, required this.text, this.color, this.icon = Icons.info_outline_rounded});

  final String text;
  final Color? color;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final tone = color ?? ZColors.info;

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: tone.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(ZRadius.card)),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, color: tone, size: 20),
          const SizedBox(width: 8),
          Expanded(child: Text(text, style: TextStyle(color: tone))),
        ],
      ),
    );
  }
}
