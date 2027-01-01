import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/config.dart';
import '../../core/theme.dart';
import 'auth_controller.dart';

/// Langkah kedua login: kode 6 angka dari Google Authenticator, atau kode pemulihan bila HP hilang.
class TwoFactorPage extends ConsumerStatefulWidget {
  const TwoFactorPage({super.key, required this.challenge});

  final String challenge;

  @override
  ConsumerState<TwoFactorPage> createState() => _TwoFactorPageState();
}

class _TwoFactorPageState extends ConsumerState<TwoFactorPage> {
  final _code = TextEditingController();
  bool _recovery = false;
  bool _loading = false;
  bool _expired = false;
  String? _error;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final code = _code.text.trim();
    if (code.isEmpty) {
      setState(() => _error = _recovery ? 'Ketik kode pemulihan.' : 'Ketik kode 6 angka.');

      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await ref.read(authControllerProvider.notifier).verifyTwoFactor(widget.challenge, code);
    } on ApiException catch (error) {
      if (mounted) {
        final errors = error.data['errors'];
        setState(() {
          _error = error.message;
          _expired = errors is Map && errors.containsKey('challenge');
          _code.clear();
        });
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  void _toggleRecovery() {
    setState(() {
      _recovery = !_recovery;
      _error = null;
      _code.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Verifikasi 2 langkah')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                _recovery
                    ? 'Ketik salah satu kode pemulihan yang Anda catat saat memasang 2FA. Tiap kode hanya bisa dipakai sekali.'
                    : 'Buka Google Authenticator, lalu ketik kode 6 angka untuk akun ${AppConfig.appName}. Kode berganti tiap 30 detik.',
                style: const TextStyle(color: ZColors.text, fontSize: 15, height: 1.45),
              ),
              const SizedBox(height: 24),
              if (_recovery)
                TextField(
                  key: const Key('recovery-code'),
                  controller: _code,
                  autofocus: true,
                  enabled: !_expired,
                  textInputAction: TextInputAction.done,
                  onSubmitted: (_) => _submit(),
                  decoration: const InputDecoration(labelText: 'Kode pemulihan'),
                )
              else
                TextField(
                  key: const Key('otp'),
                  controller: _code,
                  autofocus: true,
                  enabled: !_expired,
                  keyboardType: TextInputType.number,
                  autofillHints: const [AutofillHints.oneTimeCode],
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 28, letterSpacing: 10, fontWeight: FontWeight.w600),
                  decoration: const InputDecoration(labelText: 'Kode 6 angka', counterText: ''),
                  onChanged: (value) {
                    if (value.length == 6 && !_loading) {
                      _submit();
                    }
                  },
                ),
              if (_error != null) ...[
                const SizedBox(height: 16),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: ZColors.danger.withValues(alpha: 0.08),
                    borderRadius: BorderRadius.circular(ZRadius.control),
                  ),
                  child: Text(_error!, style: const TextStyle(color: ZColors.danger)),
                ),
              ],
              const SizedBox(height: 24),
              if (_expired)
                FilledButton(onPressed: () => context.go('/login'), child: const Text('Kembali ke halaman masuk'))
              else ...[
                FilledButton(
                  onPressed: _loading ? null : _submit,
                  child: _loading
                      ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Text('Verifikasi'),
                ),
                const SizedBox(height: 8),
                TextButton(
                  onPressed: _loading ? null : _toggleRecovery,
                  child: Text(_recovery ? 'Pakai kode dari Google Authenticator' : 'HP hilang? Pakai kode pemulihan'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
