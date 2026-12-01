import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;

const apiBaseUrl = String.fromEnvironment(
  'API_BASE_URL',
  defaultValue: 'https://localhost/api/mobile.php',
);

void main() {
  runApp(const SubZeroApp());
}

class SubZeroApp extends StatelessWidget {
  const SubZeroApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'SubZero',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xff168c87)),
        useMaterial3: true,
      ),
      home: const AppRoot(),
    );
  }
}

class MobileApi {
  MobileApi(this.baseUrl);

  final String baseUrl;
  final _client = http.Client();

  Future<Map<String, dynamic>> login(String email, String password) async {
    final response = await _client.post(
      _uri('login'),
      headers: {'Content-Type': 'application/json'},
      body: jsonEncode({'email': email, 'password': password}),
    );
    return _decode(response);
  }

  Future<Map<String, dynamic>> dashboard(String token) async {
    final response = await _client.get(
      _uri('dashboard'),
      headers: _authHeaders(token),
    );
    return _decode(response);
  }

  Future<void> logout(String token) async {
    final response = await _client.post(
      _uri('logout'),
      headers: _authHeaders(token),
    );
    _decode(response);
  }

  Future<void> submitRepair(String token, int freezerId, String description) async {
    final response = await _client.post(
      Uri.parse(baseUrl.replaceFirst('/api/mobile.php', '/faults')),
      headers: {
        ..._authHeaders(token),
        'Content-Type': 'application/json',
      },
      body: jsonEncode({
        'action': 'report',
        'freezer_id': freezerId,
        'description': description,
      }),
    );
    _decode(response);
  }

  Future<void> updateRepair(
    String token,
    String action,
    int requestId, {
    String resolutionNotes = '',
  }) async {
    final response = await _client.post(
      Uri.parse(baseUrl.replaceFirst('/api/mobile.php', '/faults')),
      headers: {
        ..._authHeaders(token),
        'Content-Type': 'application/json',
      },
      body: jsonEncode({
        'action': action,
        'request_id': requestId,
        if (resolutionNotes.isNotEmpty) 'resolution_notes': resolutionNotes,
      }),
    );
    _decode(response);
  }

  Uri _uri(String action) => Uri.parse(baseUrl).replace(queryParameters: {'action': action});

  Map<String, String> _authHeaders(String token) => {
        'Authorization': 'Bearer $token',
        'Accept': 'application/json',
      };

  Map<String, dynamic> _decode(http.Response response) {
    final decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic>) {
      throw const MobileApiException('The server returned an invalid response.');
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw MobileApiException(
        _errorMessage(decoded['error']),
        statusCode: response.statusCode,
      );
    }
    return decoded;
  }

  String _errorMessage(Object? code) {
    return switch (code) {
      'invalid_credentials' => 'Email or password is incorrect.',
      'web_dashboard_required' => 'Super admins must use the web dashboard.',
      'authentication_required' => 'Your session expired. Please sign in again.',
      'freezer_unavailable' => 'That freezer is currently unavailable.',
      'fault_report_already_open' => 'There is already an open report for that freezer.',
      'freezer_not_found' => 'The selected freezer could not be found.',
      'request_not_startable' => 'This repair can no longer be started.',
      'request_not_completable' => 'This repair is not ready to be completed.',
      'assigned_request_not_found' => 'This repair is no longer assigned to you.',
      'service_unavailable' => 'The service is temporarily unavailable. Try again.',
      _ => 'Request failed (${code ?? 'unknown_error'}).',
    };
  }
}

class MobileApiException implements Exception {
  const MobileApiException(this.message, {this.statusCode});

  final String message;
  final int? statusCode;

  @override
  String toString() => message;
}

class AppRoot extends StatefulWidget {
  const AppRoot({super.key});

  @override
  State<AppRoot> createState() => _AppRootState();
}

class _AppRootState extends State<AppRoot> {
  static const _storage = FlutterSecureStorage();
  final _api = MobileApi(apiBaseUrl);
  String? _token;
  Map<String, dynamic>? _dashboard;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _restoreSession();
  }

  Future<void> _restoreSession() async {
    try {
      final token = await _storage.read(key: 'access_token');
      if (token != null) {
        final data = await _api.dashboard(token);
        if (!mounted) return;
        setState(() {
          _token = token;
          _dashboard = data;
        });
      }
    } on MobileApiException catch (exception) {
      if (exception.statusCode == 401 || exception.statusCode == 403) {
        await _storage.delete(key: 'access_token');
      } else {
        _error = exception.message;
      }
    } catch (_) {
      _error = 'Could not connect. Check the API URL and your connection.';
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _signIn(String email, String password) async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final result = await _api.login(email, password);
      final token = result['token'] as String;
      final dashboard = await _api.dashboard(token);
      await _storage.write(key: 'access_token', value: token);
      if (!mounted) return;
      setState(() {
        _token = token;
        _dashboard = dashboard;
      });
    } on MobileApiException catch (exception) {
      if (exception.statusCode == 401) {
        await _storage.delete(key: 'access_token');
        if (mounted) {
          setState(() {
            _token = null;
            _dashboard = null;
            _error = exception.message;
          });
        }
      } else if (mounted) {
        setState(() => _error = exception.message);
      }
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Could not connect. Check the API URL and your connection.');
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _signOut() async {
    final token = _token;
    if (token != null) {
      try {
        await _api.logout(token);
      } on MobileApiException catch (exception) {
        if (mounted) setState(() => _error = exception.message);
      } catch (_) {
        if (mounted) setState(() => _error = 'Could not reach the server to sign out.');
      }
    }
    await _storage.delete(key: 'access_token');
    if (mounted) {
      setState(() {
        _token = null;
        _dashboard = null;
      });
    }
  }

  Future<void> _refresh() async {
    final token = _token;
    if (token == null) return;
    setState(() => _error = null);
    try {
      final dashboard = await _api.dashboard(token);
      if (mounted) setState(() => _dashboard = dashboard);
    } on MobileApiException catch (exception) {
      if (exception.statusCode == 401 || exception.statusCode == 403) {
        await _storage.delete(key: 'access_token');
        if (mounted) {
          setState(() {
            _token = null;
            _dashboard = null;
            _error = exception.message;
          });
        }
      } else if (mounted) {
        setState(() => _error = exception.message);
      }
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not refresh dashboard.');
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading && _token == null && _dashboard == null) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_token == null || _dashboard == null) {
      return LoginScreen(
        loading: _loading,
        error: _error,
        onSubmit: _signIn,
      );
    }
    return DashboardScreen(
      api: _api,
      token: _token!,
      data: _dashboard!,
      error: _error,
      onRefresh: _refresh,
      onSignOut: _signOut,
    );
  }
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({
    required this.loading,
    required this.error,
    required this.onSubmit,
    super.key,
  });

  final bool loading;
  final String? error;
  final Future<void> Function(String email, String password) onSubmit;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Icon(Icons.ac_unit, size: 48, color: Color(0xff168c87)),
                    const SizedBox(height: 12),
                    Text('SubZero', style: Theme.of(context).textTheme.headlineMedium, textAlign: TextAlign.center),
                    const SizedBox(height: 8),
                    Text('Sign in to your mobile workspace', textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodyMedium),
                    const SizedBox(height: 28),
                    TextFormField(
                      controller: _email,
                      keyboardType: TextInputType.emailAddress,
                      autocorrect: false,
                      decoration: const InputDecoration(labelText: 'Email', border: OutlineInputBorder()),
                      validator: (value) => value == null || value.trim().isEmpty ? 'Enter your email.' : null,
                    ),
                    const SizedBox(height: 14),
                    TextFormField(
                      controller: _password,
                      obscureText: true,
                      decoration: const InputDecoration(labelText: 'Password', border: OutlineInputBorder()),
                      validator: (value) => value == null || value.isEmpty ? 'Enter your password.' : null,
                      onFieldSubmitted: (_) => _submit(),
                    ),
                    if (widget.error != null) ...[
                      const SizedBox(height: 14),
                      Text(widget.error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
                    ],
                    const SizedBox(height: 20),
                    FilledButton(
                      onPressed: widget.loading ? null : _submit,
                      child: widget.loading
                          ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                          : const Text('Sign in'),
                    ),
                    const SizedBox(height: 12),
                    Text('Super-admin accounts use the web dashboard.', textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodySmall),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  void _submit() {
    if (_formKey.currentState!.validate()) {
      widget.onSubmit(_email.text.trim(), _password.text);
    }
  }
}

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({
    required this.api,
    required this.token,
    required this.data,
    required this.error,
    required this.onRefresh,
    required this.onSignOut,
    super.key,
  });

  final MobileApi api;
  final String token;
  final Map<String, dynamic> data;
  final String? error;
  final Future<void> Function() onRefresh;
  final Future<void> Function() onSignOut;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  bool _busy = false;

  Map<String, dynamic> get _user => Map<String, dynamic>.from(widget.data['user'] as Map);
  List<Map<String, dynamic>> get _freezers =>
      (widget.data['freezers'] as List).map((item) => Map<String, dynamic>.from(item as Map)).toList();
  List<Map<String, dynamic>> get _repairs =>
      (widget.data['repairs'] as List).map((item) => Map<String, dynamic>.from(item as Map)).toList();
  String get _role => _user['role'] as String;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(
        title: const Text('SubZero'),
        actions: [
          IconButton(onPressed: _busy ? null : widget.onRefresh, icon: const Icon(Icons.refresh), tooltip: 'Refresh'),
          IconButton(onPressed: _busy ? null : widget.onSignOut, icon: const Icon(Icons.logout), tooltip: 'Sign out'),
        ],
      ),
      floatingActionButton: _role == 'outlet_manager'
          ? FloatingActionButton.extended(
              onPressed: _busy ? null : _reportFault,
              icon: const Icon(Icons.build_outlined),
              label: const Text('Report fault'),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: widget.onRefresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
          children: [
            Text('Hello, ${_user['name']}', style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            Text(_roleLabel(_role), style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.primary)),
            const SizedBox(height: 16),
            if (widget.error != null) ...[
              _MessageCard(message: widget.error!, isError: true),
              const SizedBox(height: 12),
            ],
            const _MessageCard(
              message: 'Temperature readings are demo data. This app is not connected to sensors.',
              isError: false,
            ),
            const SizedBox(height: 16),
            _SectionTitle(title: 'Freezers', trailing: '${_freezers.length}'),
            if (_freezers.isEmpty)
              const _EmptyCard(message: 'No freezers are available for this account yet.')
            else
              ..._freezers.map(_freezerCard),
            if (_role != 'field_officer') ...[
              const SizedBox(height: 20),
              _SectionTitle(title: _role == 'technician' ? 'Assigned repair jobs' : 'Fault reports', trailing: '${_repairs.length}'),
              if (_repairs.isEmpty)
                const _EmptyCard(message: 'No repair requests to show.')
              else
                ..._repairs.map(_repairCard),
            ],
            if (_busy) const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator())),
          ],
        ),
      ),
    );
  }

  Widget _freezerCard(Map<String, dynamic> freezer) {
    return Card(
      margin: const EdgeInsets.only(top: 10),
      child: ListTile(
        leading: const CircleAvatar(child: Icon(Icons.ac_unit)),
        title: Text(freezer['name'] as String? ?? 'Freezer'),
        subtitle: Text('${freezer['serial_number'] ?? ''}\n${freezer['location'] ?? ''}'),
        isThreeLine: true,
        trailing: _StatusChip(status: freezer['status'] as String? ?? 'deployed'),
      ),
    );
  }

  Widget _repairCard(Map<String, dynamic> repair) {
    final status = repair['status'] as String? ?? 'open';
    final canStart = _role == 'technician' && status == 'open';
    final canComplete = _role == 'technician' && status == 'under_repair';
    return Card(
      margin: const EdgeInsets.only(top: 10),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(child: Text(repair['freezer_name'] as String? ?? 'Freezer', style: const TextStyle(fontWeight: FontWeight.w700))),
                _StatusChip(status: status),
              ],
            ),
            const SizedBox(height: 6),
            Text(repair['description'] as String? ?? ''),
            if ((repair['resolution_notes'] as String? ?? '').isNotEmpty) ...[
              const SizedBox(height: 8),
              Text('Resolution: ${repair['resolution_notes']}'),
            ],
            if (canStart || canComplete) ...[
              const SizedBox(height: 12),
              Align(
                alignment: Alignment.centerRight,
                child: FilledButton.tonal(
                  onPressed: _busy ? null : () => canStart ? _changeRepair(repair, 'start') : _completeRepair(repair),
                  child: Text(canStart ? 'Start repair' : 'Complete repair'),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Future<void> _reportFault() async {
    final freezers = _freezers.where((item) => item['status'] == 'deployed').toList();
    if (freezers.isEmpty) {
      _showMessage('There are no available freezers to report.');
      return;
    }
    final description = TextEditingController();
    var freezerId = freezers.first['id'] as int;
    final result = await showDialog<(int, String)>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Report a freezer fault'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                value: freezerId,
                decoration: const InputDecoration(labelText: 'Freezer'),
                items: freezers
                    .map((item) => DropdownMenuItem<int>(
                          value: item['id'] as int,
                          child: Text(item['name'] as String, overflow: TextOverflow.ellipsis),
                        ))
                    .toList(),
                onChanged: (value) {
                  if (value != null) setDialogState(() => freezerId = value);
                },
              ),
              const SizedBox(height: 12),
              TextField(
                controller: description,
                minLines: 3,
                maxLines: 5,
                maxLength: 5000,
                decoration: const InputDecoration(
                  labelText: 'Describe the problem',
                  alignLabelWithHint: true,
                  border: OutlineInputBorder(),
                ),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
            FilledButton(
              onPressed: () {
                final text = description.text.trim();
                if (text.isNotEmpty) Navigator.pop(context, (freezerId, text));
              },
              child: const Text('Submit report'),
            ),
          ],
        ),
      ),
    );
    description.dispose();
    if (result == null) return;
    setState(() => _busy = true);
    try {
      await widget.api.submitRepair(widget.token, result.$1, result.$2);
      await widget.onRefresh();
      _showMessage('Fault report submitted.');
    } on MobileApiException catch (exception) {
      _showMessage(exception.message);
    } catch (_) {
      _showMessage('Could not submit the fault report.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _changeRepair(Map<String, dynamic> repair, String action) async {
    setState(() => _busy = true);
    try {
      await widget.api.updateRepair(widget.token, action, repair['id'] as int);
      await widget.onRefresh();
      _showMessage('Repair status updated.');
    } on MobileApiException catch (exception) {
      _showMessage(exception.message);
    } catch (_) {
      _showMessage('Could not update the repair.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _completeRepair(Map<String, dynamic> repair) async {
    final notes = TextEditingController();
    final value = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Complete repair'),
        content: TextField(
          controller: notes,
          minLines: 3,
          maxLines: 5,
          maxLength: 5000,
          decoration: const InputDecoration(
            labelText: 'Resolution notes',
            border: OutlineInputBorder(),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            onPressed: () {
              final text = notes.text.trim();
              if (text.isNotEmpty) Navigator.pop(context, text);
            },
            child: const Text('Mark complete'),
          ),
        ],
      ),
    );
    notes.dispose();
    if (value == null) return;
    setState(() => _busy = true);
    try {
      await widget.api.updateRepair(
        widget.token,
        'complete',
        repair['id'] as int,
        resolutionNotes: value,
      );
      await widget.onRefresh();
      _showMessage('Repair marked complete.');
    } on MobileApiException catch (exception) {
      _showMessage(exception.message);
    } catch (_) {
      _showMessage('Could not complete the repair.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _showMessage(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.title, required this.trailing});

  final String title;
  final String trailing;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(child: Text(title, style: Theme.of(context).textTheme.titleLarge)),
        Text(trailing, style: Theme.of(context).textTheme.titleMedium),
      ],
    );
  }
}

class _StatusChip extends StatelessWidget {
  const _StatusChip({required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final label = switch (status) {
      'under_repair' => 'Under repair',
      'deployed' => 'Deployed',
      _ => 'Open',
    };
    return Chip(label: Text(label, style: const TextStyle(fontSize: 12)));
  }
}

class _MessageCard extends StatelessWidget {
  const _MessageCard({required this.message, required this.isError});

  final String message;
  final bool isError;

  @override
  Widget build(BuildContext context) {
    final color = isError ? Theme.of(context).colorScheme.errorContainer : Theme.of(context).colorScheme.secondaryContainer;
    return Card(
      color: color,
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Text(message),
      ),
    );
  }
}

class _EmptyCard extends StatelessWidget {
  const _EmptyCard({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(top: 10),
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Text(message),
      ),
    );
  }
}

String _roleLabel(String role) => switch (role) {
      'field_officer' => 'Field officer',
      'outlet_manager' => 'Outlet manager',
      'technician' => 'Technician',
      _ => role,
    };
