import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/config.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../attendance/camera_page.dart';
import '../auth/auth_controller.dart';
import '../auth/auth_repository.dart';
import '../security/security_repository.dart';
import '../security/security_section.dart';

class ProfilePage extends ConsumerStatefulWidget {
  const ProfilePage({super.key});

  @override
  ConsumerState<ProfilePage> createState() => _ProfilePageState();
}

class _ProfilePageState extends ConsumerState<ProfilePage> {
  bool _uploading = false;

  Future<void> _changePhoto() async {
    final path = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => const CameraPage(title: 'Foto Profil')),
    );
    if (path == null || !mounted) {
      return;
    }
    setState(() => _uploading = true);
    try {
      final profile = await ref.read(authRepositoryProvider).updatePhoto(path);
      ref.read(authControllerProvider.notifier).updateProfile(profile);
      PaintingBinding.instance.imageCache.clear();
    } on ApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) {
        setState(() => _uploading = false);
      }
    }
  }

  Future<void> _logout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Keluar dari aplikasi?'),
        content: const Text('Anda perlu login lagi dengan NIP dan password.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('Keluar')),
        ],
      ),
    );
    if (confirmed == true) {
      await ref.read(authControllerProvider.notifier).logout();
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = ref.watch(authControllerProvider).value;
    final profile = session?.profile;

    return Scaffold(
      appBar: AppBar(title: const Text('Profil')),
      body: profile == null
          ? ErrorView(
              error: const ApiException('Profil belum dimuat. Periksa koneksi internet.'),
              onRetry: () => ref.read(authControllerProvider.notifier).refreshProfile(),
            )
          : RefreshIndicator(
              onRefresh: () async {
                ref.invalidate(securityStateProvider);
                await ref.read(authControllerProvider.notifier).refreshProfile();
              },
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                children: [
                  Center(
                    child: Stack(
                      children: [
                        Avatar(name: profile.name, photoUrl: profile.photoUrl, radius: 48),
                        Positioned(
                          right: 0,
                          bottom: 0,
                          child: IconButton.filled(
                            tooltip: 'Ganti foto profil',
                            onPressed: _uploading ? null : _changePhoto,
                            icon: _uploading
                                ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
                                : const Icon(Icons.camera_alt_rounded, size: 18),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),
                  Text(profile.name, textAlign: TextAlign.center, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
                  Text(
                    '${profile.nip} · ${profile.position ?? '-'}',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: ZColors.muted),
                  ),
                  const SizedBox(height: 20),
                  _InfoCard(profile: profile),
                  const SizedBox(height: 16),
                  const SecuritySection(),
                  const SizedBox(height: 16),
                  Card(
                    child: Column(
                      children: [
                        ListTile(
                          leading: const Icon(Icons.edit_calendar_outlined),
                          title: const Text('Koreksi absensi'),
                          subtitle: const Text('Lupa absen atau jam tercatat salah'),
                          trailing: const Icon(Icons.chevron_right),
                          onTap: () => context.push('/requests/attendance-corrections'),
                        ),
                        if (profile.hasModule('assets')) ...[
                          const Divider(height: 1),
                          ListTile(
                            leading: const Icon(Icons.inventory_2_outlined),
                            title: const Text('Aset saya'),
                            subtitle: const Text('Aset perusahaan yang Anda pegang'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => context.push('/assets'),
                          ),
                          const Divider(height: 1),
                          ListTile(
                            leading: const Icon(Icons.shopping_cart_outlined),
                            title: const Text('Pengajuan pengeluaran'),
                            subtitle: const Text('Pembelian barang/jasa untuk operasional'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => context.push('/requests/expenditure-requests'),
                          ),
                        ],
                        if (profile.hasModule('resignation')) ...[
                          const Divider(height: 1),
                          ListTile(
                            leading: const Icon(Icons.exit_to_app_rounded),
                            title: const Text('Ajukan resign'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => context.push('/requests/resignations'),
                          ),
                        ],
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.lock_reset_rounded),
                          title: const Text('Ganti password'),
                          trailing: const Icon(Icons.chevron_right),
                          onTap: () => context.push('/profile/password'),
                        ),
                        const Divider(height: 1),
                        ListTile(
                          leading: const Icon(Icons.logout_rounded, color: ZColors.danger),
                          title: const Text('Keluar', style: TextStyle(color: ZColors.danger)),
                          onTap: _logout,
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                  const Text(
                    '${AppConfig.appName} · ${AppConfig.companyName}',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: ZColors.muted, fontSize: 12),
                  ),
                ],
              ),
            ),
    );
  }
}

class _InfoCard extends StatelessWidget {
  const _InfoCard({required this.profile});

  final EmployeeProfile profile;

  @override
  Widget build(BuildContext context) {
    final rows = <(String, String?)>[
      ('Departemen', profile.department),
      ('Cabang', profile.branch),
      ('Area penempatan', profile.area?.name),
      ('Status', profile.employmentStatus),
      ('Tanggal masuk', profile.joinDate == null ? null : Fmt.shortDate(profile.joinDate!)),
      ('Akhir kontrak', profile.contractEnd == null ? null : Fmt.shortDate(profile.contractEnd!)),
      ('Atasan', profile.supervisorName),
      ('No. HP', profile.phone),
    ];

    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Column(
          children: [
            for (final (label, value) in rows)
              if (value != null && value.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      SizedBox(width: 130, child: Text(label, style: const TextStyle(color: ZColors.muted))),
                      Expanded(child: Text(value, style: const TextStyle(fontWeight: FontWeight.w500))),
                    ],
                  ),
                ),
          ],
        ),
      ),
    );
  }
}
