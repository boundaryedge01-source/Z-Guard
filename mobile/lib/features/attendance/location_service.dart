import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';

class LocationFix {
  const LocationFix({
    required this.latitude,
    required this.longitude,
    required this.accuracyM,
    required this.isMocked,
  });

  final double latitude;
  final double longitude;
  final double accuracyM;
  final bool isMocked;
}

class LocationException implements Exception {
  const LocationException(this.message, {this.canOpenSettings = false});

  final String message;
  final bool canOpenSettings;

  @override
  String toString() => message;
}

/// Mengambil lokasi GPS saat ini. Dibuat abstrak agar bisa diganti di test.
abstract class LocationService {
  Future<LocationFix> current();

  double distanceMeters(double fromLat, double fromLng, double toLat, double toLng);

  Future<void> openSettings();
}

class GeolocatorLocationService implements LocationService {
  @override
  Future<LocationFix> current() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw const LocationException('GPS tidak aktif. Aktifkan lokasi (GPS) di HP Anda.', canOpenSettings: true);
    }

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied) {
      throw const LocationException('Izin lokasi ditolak. Absensi membutuhkan izin lokasi.');
    }
    if (permission == LocationPermission.deniedForever) {
      throw const LocationException(
        'Izin lokasi diblokir. Buka pengaturan aplikasi dan izinkan akses lokasi.',
        canOpenSettings: true,
      );
    }

    final position = await Geolocator.getCurrentPosition(
      locationSettings: AndroidSettings(
        accuracy: LocationAccuracy.best,
        timeLimit: const Duration(seconds: 20),
        forceLocationManager: false,
      ),
    );

    return LocationFix(
      latitude: position.latitude,
      longitude: position.longitude,
      accuracyM: position.accuracy,
      isMocked: position.isMocked,
    );
  }

  @override
  double distanceMeters(double fromLat, double fromLng, double toLat, double toLng) =>
      Geolocator.distanceBetween(fromLat, fromLng, toLat, toLng);

  @override
  Future<void> openSettings() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      await Geolocator.openLocationSettings();
    } else {
      await Geolocator.openAppSettings();
    }
  }
}

final locationServiceProvider = Provider<LocationService>((ref) => GeolocatorLocationService());
