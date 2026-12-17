import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import 'assets_repository.dart';

/// Aset perusahaan yang sedang dipegang pegawai; serah terima baru dikonfirmasi dari sini.
class MyAssetsPage extends ConsumerStatefulWidget {
  const MyAssetsPage({super.key});

  @override
  ConsumerState<MyAssetsPage> createState() => _MyAssetsPageState();
}

class _MyAssetsPageState extends ConsumerState<MyAssetsPage> {
  int? _confirming;

  Future<void> _confirm(HeldAsset asset) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Konfirmasi terima aset?'),
        content: Text('${asset.name} (${asset.code}) sudah Anda terima dalam kondisi baik.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('Ya, sudah diterima')),
        ],
      ),
    );
    if (ok != true || !mounted) {
      return;
    }

    setState(() => _confirming = asset.assignmentId);
    try {
      final message = await ref.read(assetsRepositoryProvider).confirm(asset.assignmentId);
      ref.invalidate(myAssetsProvider);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      }
    } on ApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) {
        setState(() => _confirming = null);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final assets = ref.watch(myAssetsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Aset Saya')),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(myAssetsProvider.future),
        child: switch (assets) {
          AsyncData(:final value) when value.isEmpty => ListView(
              children: const [
                SizedBox(height: 120),
                Icon(Icons.inventory_2_outlined, size: 48, color: ZColors.muted),
                SizedBox(height: 8),
                Text(
                  'Tidak ada aset perusahaan yang Anda pegang.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: ZColors.muted),
                ),
              ],
            ),
          AsyncData(:final value) => ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: value.length,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (_, index) => _AssetCard(
                asset: value[index],
                busy: _confirming == value[index].assignmentId,
                onConfirm: () => _confirm(value[index]),
              ),
            ),
          AsyncError(:final error) => ListView(
              children: [
                const SizedBox(height: 120),
                ErrorView(error: error, onRetry: () => ref.invalidate(myAssetsProvider)),
              ],
            ),
          _ => const Center(child: CircularProgressIndicator()),
        },
      ),
    );
  }
}

class _AssetCard extends StatelessWidget {
  const _AssetCard({required this.asset, required this.busy, required this.onConfirm});

  final HeldAsset asset;
  final bool busy;
  final VoidCallback onConfirm;

  @override
  Widget build(BuildContext context) {
    final rows = <(String, String?)>[
      ('Kode', asset.code),
      ('Kategori', asset.category),
      ('No. seri', asset.serialNo),
      ('Diserahkan', asset.assignedAt == null ? null : Fmt.shortDate(asset.assignedAt!)),
      ('Oleh', asset.assignedBy),
      ('Catatan', asset.note),
    ];

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(Icons.inventory_2_outlined, color: ZColors.primary),
                const SizedBox(width: 8),
                Expanded(child: Text(asset.name, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700))),
              ],
            ),
            const SizedBox(height: 8),
            for (final (label, value) in rows)
              if (value != null && value.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 3),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      SizedBox(width: 96, child: Text(label, style: const TextStyle(color: ZColors.muted))),
                      Expanded(child: Text(value)),
                    ],
                  ),
                ),
            const SizedBox(height: 12),
            if (asset.needsConfirmation)
              FilledButton.icon(
                onPressed: busy ? null : onConfirm,
                icon: busy
                    ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.check_rounded),
                label: const Text('Konfirmasi terima'),
              )
            else
              Row(
                children: [
                  const Icon(Icons.verified_outlined, color: ZColors.success, size: 18),
                  const SizedBox(width: 6),
                  Text(
                    'Diterima ${Fmt.shortDate(asset.confirmedAt!)}',
                    style: const TextStyle(color: ZColors.success, fontWeight: FontWeight.w500),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
