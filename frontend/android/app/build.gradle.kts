plugins {
    id("com.android.application")
}

fun quoted(name: String): String = "\"${providers.gradleProperty(name).get()}\""

android {
    namespace = "com.busbooking.passenger"
    compileSdk = 36

    defaultConfig {
        applicationId = "com.busbooking.passenger"
        minSdk = 26
        targetSdk = 36
        versionCode = 2
        versionName = "1.1.0"

        buildConfigField("String", "API_URL", quoted("API_URL"))
        buildConfigField("String", "WEB_URL", quoted("WEB_URL"))
    }

    buildFeatures {
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildTypes {
        debug {
            // Plain HTTP is only allowed in debug builds, for the local emulator stack.
            manifestPlaceholders["usesCleartextTraffic"] = "true"
        }
        release {
            isMinifyEnabled = false
            manifestPlaceholders["usesCleartextTraffic"] = "false"
            signingConfig = signingConfigs.getByName("debug")
        }
    }
}

dependencies {
    implementation("androidx.appcompat:appcompat:1.7.0")
    implementation("com.google.android.material:material:1.12.0")

    testImplementation("junit:junit:4.13.2")
}
