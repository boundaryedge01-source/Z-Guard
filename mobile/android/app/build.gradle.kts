import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

/**
 * White label: `tool/build_tenant.dart` menulis android/tenant.properties untuk perusahaan yang dibangun
 * (applicationId, nama aplikasi, folder ikon, file kunci rilis). Tanpa file itu, build memakai identitas ALTERA.
 */
val tenantProperties = Properties().apply {
    val file = rootProject.file("tenant.properties")
    if (file.exists()) file.inputStream().use { load(it) }
}
val keyProperties = Properties().apply {
    tenantProperties.getProperty("keyProperties")?.let { path ->
        val file = file(path)
        if (file.exists()) file.inputStream().use { load(it) }
    }
}

android {
    namespace = "id.co.zguard.zguard"
    // flutter_local_notifications dan androidx.core 1.19 butuh compileSdk 37 (tidak mengubah HP yang didukung).
    compileSdk = maxOf(flutter.compileSdkVersion, 37)
    ndkVersion = flutter.ndkVersion

    buildFeatures {
        resValues = true
    }

    compileOptions {
        // Dibutuhkan flutter_local_notifications (pengingat patroli terjadwal) di Android lama.
        isCoreLibraryDesugaringEnabled = true
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = tenantProperties.getProperty("applicationId", "id.co.altera.app")
        // Tautan balik login Google (flutter_web_auth_2); sama dengan AppConfig.authScheme di Dart.
        manifestPlaceholders["authScheme"] = applicationId!!.lowercase().replace('_', '-')
        resValue("string", "app_name", tenantProperties.getProperty("appName", "ALTERA"))
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        // Android 8.0+: deteksi lokasi palsu (isMocked) dan kamera yang stabil.
        minSdk = 26
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (keyProperties.getProperty("storeFile") != null) {
            create("release") {
                storeFile = file(keyProperties.getProperty("storeFile"))
                storePassword = keyProperties.getProperty("storePassword")
                keyAlias = keyProperties.getProperty("keyAlias")
                keyPassword = keyProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            // Kunci rilis per perusahaan (tenants/<kode>/key.properties); tanpa itu memakai kunci debug.
            signingConfig = signingConfigs.findByName("release") ?: signingConfigs.getByName("debug")
        }
    }

    // Ikon/warna peluncur per perusahaan menimpa resource bawaan (tenants/<kode>/res).
    tenantProperties.getProperty("resDir")?.let { resDir ->
        listOf("debug", "profile", "release").forEach { buildType ->
            sourceSets.getByName(buildType).res.srcDir(resDir)
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}
