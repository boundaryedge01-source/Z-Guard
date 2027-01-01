import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../auth/auth_controller.dart';
import 'qr_matrix.dart';
import 'security_repository.dart';

/// Pasang verifikasi 2 langkah (Google Authenticator). Wajib untuk atasan, pilihan untuk satpam.
class TwoFactorSetupPage extends ConsumerStatefulWidget {
  const TwoFactorSetupPage({super.key});

  @override
  ConsumerState<TwoFactorSetupPage> createState() => _TwoFactorSetupPageState();
}

class _TwoFactorSetupPageState extends ConsumerState<TwoFactorSetupPage> {
  final _code = TextEditingController();
  late Future<TwoFactorSetup> _setup = _load();
  bool _saving = false;
  String? _error;
  List<String>? _recoveryCodes;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<TwoFactorSetup> _load() => ref.read(securityRepositoryProvider).startTwoFactor();

  Future<void> _confirm() async {
    final code = _code.text.trim();
    if (code.length != 6) {
      setState(() => _error = 'Ketik 6 angka dari Google Authenticator.');

      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final codes = await ref.read(securityRepositoryProvider).confirmTwoFactor(code);
      if (mounted) {
        setState(() => _recoveryCodes = codes);
      }
    } on ApiException catch (error) {
      if (mounted) {
        setState(() => _error = error.message);
      }
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  void _finish(bool forced) {
    ref.read(authControllerProvider.notifier).markMfaSetUp();
    ref.invalidate(securityStateProvider);
    if (forced) {
      context.go('/home');
    } else {
      context.pop();
    }
  }

  Future<void> _copy(String text, String message) async {
    await Clipboard.setData(ClipboardData(text: text));
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final forced = ref.watch(authControllerProvider).value?.mfaSetupRequired ?? false;
    final codes = _recoveryCodes;

    return PopScope(
      canPop: !forced,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Pasang 2FA'),
          automaticallyImplyLeading: !forced,
          actions: [
            if (forced)
              TextButton(
                onPressed: () => ref.read(authControllerProvider.notifier).logout(),
                child: const Text('Keluar'),
              ),
          ],
        ),
        body: SafeArea(
          child: codes != null
              ? _RecoveryCodesView(
                  codes: codes,
                  onCopy: () => _copy(codes.join('\n'), 'Kode pemulihan disalin.'),
                  onDone: () => _finish(forced),
                )
              : FutureBuilder<TwoFactorSetup>(
                  future: _setup,
                  builder: (context, snapshot) {
                    if (snapshot.hasError) {
                      return ErrorView(error: snapshot.error!, onRetry: () => setState(() => _setup = _load()));
                    }
                    final setup = snapshot.data;
                    if (setup == null) {
                      return const Center(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            CircularProgressIndicator(),
                            SizedBox(height: 12),
                            Text('Menyiapkan kunci 2FA', style: TextStyle(color: ZColors.muted)),
                          ],
                        ),
                      );
                    }

                    return _setupForm(setup, forced);
                  },
                ),
        ),
      ),
    );
  }

  Widget _setupForm(TwoFactorSetup setup, bool forced) {
    final groupedKey = RegExp('.{1,4}').allMatches(setup.secret).map((match) => match.group(0)).join(' ');

    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
      children: [
        if (forced) ...[
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: ZColors.warning.withValues(alpha: 0.08),
              borderRadius: BorderRadius.circular(ZRadius.control),
            ),
            child: const Text(
              'Akun atasan wajib memakai verifikasi 2 langkah. Pasang sekali; setiap masuk, aplikasi meminta kode dari Google Authenticator.',
              style: TextStyle(color: ZColors.text, height: 1.4),
            ),
          ),
          const SizedBox(height: 20),
        ],
        const _Step(number: 1, text: 'Pasang aplikasi Google Authenticator dari Play Store, lalu buka.'),
        const _Step(
          number: 2,
          text: 'Ketuk tombol +, pilih "Masukkan kunci penyiapan". Isi nama akun bebas, tempel kunci di bawah, '
              'pilih "Berbasis waktu", lalu ketuk Tambahkan.',
        ),
        Padding(
          padding: const EdgeInsets.only(left: 36, bottom: 8),
          child: Container(
            padding: const EdgeInsets.fromLTRB(12, 4, 4, 4),
            decoration: BoxDecoration(
              border: Border.all(color: ZColors.border),
              borderRadius: BorderRadius.circular(ZRadius.control),
            ),
            child: Row(
              children: [
                Expanded(
                  child: SelectableText(
                    groupedKey,
                    key: const Key('setup-key'),
                    style: const TextStyle(fontFamily: 'monospace', fontSize: 16, fontWeight: FontWeight.w600, letterSpacing: 1),
                  ),
                ),
                IconButton(
                  tooltip: 'Salin kunci',
                  onPressed: () => _copy(setup.secret, 'Kunci disalin. Tempel di Google Authenticator.'),
                  icon: const Icon(Icons.copy_rounded),
                ),
              ],
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.only(left: 36, bottom: 16),
          child: Theme(
            data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
            child: ExpansionTile(
              tilePadding: EdgeInsets.zero,
              title: const Text('Google Authenticator ada di HP lain? Pindai kode QR', style: TextStyle(fontSize: 14)),
              children: [
                Center(
                  child: QrMatrix(rows: setup.qr, semanticLabel: 'Kode QR untuk Google Authenticator'),
                ),
                const SizedBox(height: 8),
              ],
            ),
          ),
        ),
        const _Step(number: 3, text: 'Ketik kode 6 angka yang muncul di Google Authenticator.'),
        Padding(
          padding: const EdgeInsets.only(left: 36),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextField(
                key: const Key('setup-code'),
                controller: _code,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 24, letterSpacing: 8, fontWeight: FontWeight.w600),
                decoration: const InputDecoration(labelText: 'Kode 6 angka', counterText: ''),
                onSubmitted: (_) => _confirm(),
              ),
              if (_error != null) ...[
                const SizedBox(height: 12),
                Text(_error!, style: const TextStyle(color: ZColors.danger)),
              ],
              const SizedBox(height: 16),
              FilledButton(
                onPressed: _saving ? null : _confirm,
                child: _saving
                    ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Text('Aktifkan 2FA'),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _Step extends StatelessWidget {
  const _Step({required this.number, required this.text});

  final int number;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 36,
            child: Text('$number.', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: ZColors.primary)),
          ),
          Expanded(child: Text(text, style: const TextStyle(fontSize: 15, height: 1.45, color: ZColors.text))),
        ],
      ),
    );
  }
}

class _RecoveryCodesView extends StatelessWidget {
  const _RecoveryCodesView({required this.codes, required this.onCopy, required this.onDone});

  final List<String> codes;
  final VoidCallback onCopy;
  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
      children: [
        const Row(
          children: [
            Icon(Icons.verified_user_outlined, color: ZColors.success),
            SizedBox(width: 8),
            Expanded(
              child: Text('Verifikasi 2 langkah aktif', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            ),
          ],
        ),
        const SizedBox(height: 12),
        const Text(
          'Catat kode pemulihan ini di buku atau simpan di tempat aman. Bila HP hilang, satu kode bisa dipakai '
          'sekali untuk masuk. Kode ini tidak ditampilkan lagi.',
          style: TextStyle(fontSize: 15, height: 1.45),
        ),
        const SizedBox(height: 16),
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            border: Border.all(color: ZColors.border),
            borderRadius: BorderRadius.circular(ZRadius.control),
          ),
          child: SelectableText(
            codes.join('\n'),
            key: const Key('recovery-codes'),
            style: const TextStyle(fontFamily: 'monospace', fontSize: 15, height: 1.6),
          ),
        ),
        const SizedBox(height: 12),
        OutlinedButton.icon(onPressed: onCopy, icon: const Icon(Icons.copy_rounded), label: const Text('Salin semua kode')),
        const SizedBox(height: 12),
        FilledButton(onPressed: onDone, child: const Text('Sudah saya catat')),
      ],
    );
  }
}
