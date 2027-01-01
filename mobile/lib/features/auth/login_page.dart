import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/branding.dart';
import '../../core/config.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import 'auth_controller.dart';
import 'auth_repository.dart';
import 'google_button.dart';

class LoginPage extends ConsumerStatefulWidget {
  const LoginPage({super.key});

  @override
  ConsumerState<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends ConsumerState<LoginPage> {
  final _formKey = GlobalKey<FormState>();
  final _nip = TextEditingController();
  final _password = TextEditingController();
  bool _obscure = true;
  bool _loading = false;
  bool _googleLoading = false;
  String? _error;

  @override
  void dispose() {
    _nip.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      _askCode(await ref.read(authControllerProvider.notifier).login(_nip.text, _password.text));
    } on ApiException catch (error) {
      if (mounted) {
        setState(() => _error = error.message);
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  Future<void> _google() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _googleLoading = true;
      _error = null;
    });
    try {
      _askCode(await ref.read(authControllerProvider.notifier).loginWithGoogle());
    } on ApiException catch (error) {
      if (mounted) {
        setState(() => _error = error.message);
      }
    } finally {
      if (mounted) {
        setState(() => _googleLoading = false);
      }
    }
  }

  /// Akun memakai 2FA: lanjut ke layar kode.
  void _askCode(MfaChallenge? challenge) {
    if (challenge != null && mounted) {
      _password.clear();
      context.push('/login/verify', extra: challenge.challenge);
    }
  }

  @override
  Widget build(BuildContext context) {
    final branding = ref.watch(brandingProvider).value;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _BrandLogo(url: branding?.logoUrl),
                    const MotifBar(),
                    const SizedBox(height: 16),
                    Text(
                      branding?.companyName ?? AppConfig.companyName,
                      style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w600, color: ZColors.text, height: 1.25),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'Masuk ke ${branding?.brandName ?? AppConfig.appName} dengan NIP dan password dari HRD.',
                      style: const TextStyle(color: ZColors.muted, fontSize: 15, height: 1.4),
                    ),
                    const SizedBox(height: 32),
                    TextFormField(
                      key: const Key('nip'),
                      controller: _nip,
                      textCapitalization: TextCapitalization.characters,
                      textInputAction: TextInputAction.next,
                      autofillHints: const [AutofillHints.username],
                      decoration: const InputDecoration(labelText: 'NIP', prefixIcon: Icon(Icons.badge_outlined)),
                      validator: (value) => (value == null || value.trim().isEmpty) ? 'NIP wajib diisi.' : null,
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      key: const Key('password'),
                      controller: _password,
                      obscureText: _obscure,
                      textInputAction: TextInputAction.done,
                      autofillHints: const [AutofillHints.password],
                      onFieldSubmitted: (_) => _submit(),
                      decoration: InputDecoration(
                        labelText: 'Password',
                        prefixIcon: const Icon(Icons.lock_outline),
                        suffixIcon: IconButton(
                          tooltip: _obscure ? 'Tampilkan password' : 'Sembunyikan password',
                          onPressed: () => setState(() => _obscure = !_obscure),
                          icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                        ),
                      ),
                      validator: (value) => (value == null || value.isEmpty) ? 'Password wajib diisi.' : null,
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
                    FilledButton(
                      onPressed: _loading || _googleLoading ? null : _submit,
                      child: _loading
                          ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                          : const Text('Masuk'),
                    ),
                    if (branding?.googleLogin ?? false) ...[
                      const SizedBox(height: 16),
                      const Row(
                        children: [
                          Expanded(child: Divider()),
                          Padding(
                            padding: EdgeInsets.symmetric(horizontal: 12),
                            child: Text('atau', style: TextStyle(color: ZColors.muted, fontSize: 13)),
                          ),
                          Expanded(child: Divider()),
                        ],
                      ),
                      const SizedBox(height: 16),
                      GoogleButton(onPressed: _loading ? null : _google, loading: _googleLoading),
                    ],
                    const SizedBox(height: 16),
                    const Text(
                      'Lupa password? Minta admin HRD meresetnya.',
                      style: TextStyle(color: ZColors.muted, fontSize: 13),
                    ),
                    const SizedBox(height: 8),
                    SelectableText(
                      'Kebijakan privasi: ${_privacyUrl()}',
                      style: const TextStyle(color: ZColors.muted, fontSize: 13),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _BrandLogo extends StatelessWidget {
  const _BrandLogo({this.url});

  final String? url;

  @override
  Widget build(BuildContext context) {
    // Tanpa logo resmi, layar cukup memakai nama perusahaan sebagai teks (tidak ada ikon buatan).
    final logoUrl = url;
    if (logoUrl == null) {
      return const SizedBox.shrink();
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 24),
      child: Align(
        alignment: Alignment.centerLeft,
        child: SizedBox(
          height: 48,
          child: Image.network(logoUrl, fit: BoxFit.contain, errorBuilder: (_, _, _) => const SizedBox.shrink()),
        ),
      ),
    );
  }
}

/// Alamat halaman kebijakan privasi di server perusahaan, diturunkan dari alamat API.
String _privacyUrl() => '${Uri.parse(AppConfig.apiUrl).origin}/kebijakan-privasi';
