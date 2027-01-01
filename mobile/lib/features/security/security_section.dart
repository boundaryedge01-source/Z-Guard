import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../auth/google_sign_in.dart';
import 'security_repository.dart';

/// Kartu Keamanan di Profil: verifikasi 2 langkah dan sambungan akun Google.
class SecuritySection extends ConsumerStatefulWidget {
  const SecuritySection({super.key});

  @override
  ConsumerState<SecuritySection> createState() => _SecuritySectionState();
}

class _SecuritySectionState extends ConsumerState<SecuritySection> {
  bool _busy = false;

  void _show(String message) {
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    }
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() => _busy = true);
    try {
      await action();
    } on ApiException catch (error) {
      _show(error.message);
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _linkGoogle() => _run(() async {
        final repository = ref.read(securityRepositoryProvider);
        final callback = await ref.read(googleBrowserFlowProvider).start(linkTicket: await repository.googleLinkTicket());
        if (callback == null) {
          return;
        }
        final linkCode = callback.linkCode;
        if (callback.error != null || linkCode == null) {
          _show(googleErrorMessage(callback.error ?? ''));

          return;
        }
        await repository.confirmGoogleLink(linkCode, callback.verifier);
        ref.invalidate(securityStateProvider);
        _show('Akun Google tersambung. Berikutnya Anda bisa masuk dengan tombol Lanjutkan dengan Google.');
      });

  Future<void> _unlinkGoogle() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Lepas akun Google?'),
        content: const Text('Setelah dilepas, masuk hanya dengan NIP dan password sampai Anda menyambungkannya lagi.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('Lepas')),
        ],
      ),
    );
    if (confirmed != true) {
      return;
    }
    await _run(() async {
      await ref.read(securityRepositoryProvider).unlinkGoogle();
      ref.invalidate(securityStateProvider);
      _show('Akun Google dilepas.');
    });
  }

  Future<void> _disableTwoFactor() async {
    final code = await showDialog<String>(context: context, builder: (_) => const _DisableTwoFactorDialog());
    if (code == null || code.isEmpty) {
      return;
    }
    await _run(() async {
      await ref.read(securityRepositoryProvider).disableTwoFactor(code);
      ref.invalidate(securityStateProvider);
      _show('Verifikasi 2 langkah dimatikan.');
    });
  }

  @override
  Widget build(BuildContext context) {
    final security = ref.watch(securityStateProvider);

    return Card(
      child: security.when(
        loading: () => const ListTile(
          leading: SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)),
          title: Text('Memuat pengaturan keamanan'),
        ),
        error: (error, _) => ListTile(
          leading: const Icon(Icons.shield_outlined),
          title: const Text('Pengaturan keamanan belum dimuat'),
          subtitle: Text(error is ApiException ? error.message : 'Periksa koneksi internet.'),
          trailing: TextButton(onPressed: () => ref.invalidate(securityStateProvider), child: const Text('Coba lagi')),
        ),
        data: (state) => Column(
          children: [
            ListTile(
              key: const Key('security-2fa'),
              leading: Icon(
                state.mfaEnabled ? Icons.verified_user_outlined : Icons.shield_outlined,
                color: state.mfaEnabled ? ZColors.success : null,
              ),
              title: const Text('Verifikasi 2 langkah'),
              subtitle: Text(_twoFactorSubtitle(state)),
              trailing: state.mfaEnabled && state.mfaRequired ? null : const Icon(Icons.chevron_right),
              enabled: !_busy,
              onTap: () {
                if (!state.mfaEnabled) {
                  context.push('/security/2fa');
                } else if (state.mfaRequired) {
                  _show('Wajib untuk akun atasan. Bila HP hilang, minta admin mereset 2FA.');
                } else {
                  _disableTwoFactor();
                }
              },
            ),
            if (state.googleAvailable || state.googleLinked) ...[
              const Divider(height: 1),
              ListTile(
                key: const Key('security-google'),
                leading: Image.asset('assets/images/google_g.png', width: 22, height: 22, excludeFromSemantics: true),
                title: const Text('Akun Google'),
                subtitle: Text(
                  state.googleLinked
                      ? 'Tersambung: ${state.googleEmail ?? 'akun Google'}'
                      : 'Belum tersambung. Hubungkan agar bisa masuk tanpa mengetik password.',
                ),
                trailing: _busy
                    ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                    : TextButton(
                        onPressed: state.googleLinked ? _unlinkGoogle : _linkGoogle,
                        child: Text(state.googleLinked ? 'Lepas' : 'Hubungkan'),
                      ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  String _twoFactorSubtitle(SecurityState state) {
    if (state.mfaEnabled) {
      return 'Aktif. Sisa ${state.recoveryCodesLeft} kode pemulihan.';
    }

    return state.mfaRequired
        ? 'Wajib untuk akun atasan. Ketuk untuk memasang.'
        : 'Belum aktif. Tambah pengaman dengan Google Authenticator.';
  }
}

class _DisableTwoFactorDialog extends StatefulWidget {
  const _DisableTwoFactorDialog();

  @override
  State<_DisableTwoFactorDialog> createState() => _DisableTwoFactorDialogState();
}

class _DisableTwoFactorDialogState extends State<_DisableTwoFactorDialog> {
  final _code = TextEditingController();

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Matikan verifikasi 2 langkah?'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text('Ketik kode 6 angka dari Google Authenticator untuk memastikan ini Anda.'),
          const SizedBox(height: 12),
          TextField(
            key: const Key('disable-2fa-code'),
            controller: _code,
            autofocus: true,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
            decoration: const InputDecoration(labelText: 'Kode 6 angka'),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
        TextButton(onPressed: () => Navigator.of(context).pop(_code.text.trim()), child: const Text('Matikan')),
      ],
    );
  }
}
