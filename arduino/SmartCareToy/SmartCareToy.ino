const char* DEVICE_ID   = "DEV001";
const char* SERVER_HOST = "10.13.69.30";


//  SYSTEM CONFIG

const char* FIRMWARE_VER = "2.1.0";
const int   SERVER_PORT  = 443;
const char* SERVER_PATH = "/production/api/receive_data.php";
const char* API_KEY      = "smartcare_esp32";

#define PUSH_INTERVAL_MS     5000
#define SAMPLE_INTERVAL_MS   50
#define WIFI_RETRY_INTERVAL  10000
#define WIFI_CONNECT_TIMEOUT 15000
#define PUSH_BACKOFF_MAX_MS  60000
#define WDT_TIMEOUT_S        30

// Battery ADC
#define BATTERY_ADC_PIN     35
#define BATTERY_DIVIDER_R1  100000
#define BATTERY_DIVIDER_R2  47000
#define BATTERY_MAX_VOLTS   4.2f
#define BATTERY_MIN_VOLTS   3.0f


#define CALM_ACCEL_MAX      0.65f
#define CALM_GYRO_MAX       32.0f
#define FOCUSED_ACCEL_MAX   3.2f
#define FOCUSED_GYRO_MAX    115.0f
#define SELFR_ACCEL_MAX     7.0f
#define SELFR_GYRO_MAX      285.0f
#define AGIT_ACCEL_MAX      10.5f
#define AGIT_GYRO_MAX       470.0f
#define THROW_ACCEL_SPIKE   11.5f
#define THROW_GYRO_SPIKE    510.0f
#define FREEFALL_ACCEL_MAX  0.3f
#define THROW_FREEFALL_MS   800
#define THROW_LATCH_MS      2500
#define AGGR_PRESSURE_MIN   50.0f

static const float ALPHA = 0.3f;


#include <Wire.h>
#include <WiFi.h>
#include <WiFiManager.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <Adafruit_MPU6050.h>
#include <Adafruit_BMP280.h>
#include <Adafruit_Sensor.h>
#include <esp_task_wdt.h>
#include <esp_attr.h>
#include "soc/soc.h"
#include "soc/rtc_cntl_reg.h"


Adafruit_MPU6050 mpu;
Adafruit_BMP280  bmp;

bool  mpuReady    = false;
bool  bmpReady    = false;
float bmpBaseline = 101325.0f;

float smoothAccelMag = 0.0f;
float smoothGyroMag  = 0.0f;
float smoothGrip     = 0.0f;
float rawAccelMag    = 0.0f;
float rawGyroMag     = 0.0f;

bool          throwSpikeDetected = false;
unsigned long throwSpikeMs       = 0;
bool          throwDetected      = false;
unsigned long throwDetectedMs    = 0;
bool          throwJustConfirmed = false;

unsigned long lastSampleMs    = 0;
unsigned long lastPushMs      = 0;
unsigned long lastWifiRetryMs = 0;
unsigned long pushIntervalMs  = PUSH_INTERVAL_MS;
int           pushFailCount   = 0;

float lastAx = 0, lastAy = 0, lastAz = 0;
float lastGx = 0, lastGy = 0, lastGz = 0;
float lastTotalAccelG = 1.0f;
float lastTempC       = 0;
float lastPressure    = 101325.0f;
float lastGrip        = 0;
int   lastBattPct     = 0;
char  lastBehavior[32] = "calm";
char  prevBehavior[32] = "calm";


//  FORWARD DECLARATIONS

void        connectWifi();
bool        readMPU(float&, float&, float&, float&, float&, float&, float&);
float       readGrip();
int         readBatteryPercent();
const char* classifyBehavior();
void        pushToServer();
void        dbg(const char* msg);


//  SAFE SERIAL

void dbg(const char* msg) {
    if (Serial) Serial.print(msg);
}

void dbgln(const char* msg) {
    if (Serial) Serial.println(msg);
}


//  SETUP

void setup() {

    WRITE_PERI_REG(RTC_CNTL_BROWN_OUT_REG, 0);

    delay(1500);

    Serial.begin(115200);
    delay(300);

    dbgln("");
    dbgln("+------------------------------------------+");
    dbgln("|   SmartCare ESP32  v2.1.0                |");
    dbgln("+------------------------------------------+");
    dbg("|  Device  : ");
    dbgln(DEVICE_ID);
    dbgln("|  WiFi    : WiFiManager (auto-connect any network)");
    dbg("|  Server  : https://");
    dbg(SERVER_HOST);
    dbgln("");
    dbgln("+------------------------------------------+");

    esp_task_wdt_config_t wdt_cfg = {
        .timeout_ms     = WDT_TIMEOUT_S * 1000,
        .idle_core_mask = 0,
        .trigger_panic  = true
    };

    esp_task_wdt_init(&wdt_cfg);
    esp_task_wdt_add(NULL);

    dbgln("[WDT] Watchdog armed (30s)");

    Wire.begin(21, 22);
    Wire.setClock(100000);
    delay(200);


    // MPU6050

    if (mpu.begin(0x68)) {

        mpuReady = true;

        mpu.setAccelerometerRange(MPU6050_RANGE_16_G);
        mpu.setGyroRange(MPU6050_RANGE_2000_DEG);
        mpu.setFilterBandwidth(MPU6050_BAND_21_HZ);

        dbgln("[MPU6050] OK  +/-16g / +/-2000 deg/s / 21Hz LPF");

    } else {

        dbgln("[MPU6050] FAIL -- SDA->GPIO21, SCL->GPIO22, AD0->GND");

    }


    // BMP280

    bool bmpFound = false;
    uint8_t bmpAddr = 0;

    for (uint8_t addr : {(uint8_t)0x76, (uint8_t)0x77}) {

        if (bmp.begin(addr)) {
            bmpFound = true;
            bmpAddr = addr;
            break;
        }

    }

    if (bmpFound) {

        bmpReady = true;

        bmp.setSampling(
            Adafruit_BMP280::MODE_NORMAL,
            Adafruit_BMP280::SAMPLING_X2,
            Adafruit_BMP280::SAMPLING_X16,
            Adafruit_BMP280::FILTER_X4,
            Adafruit_BMP280::STANDBY_MS_63
        );

        delay(500);

        float sum = 0;

        for (int i = 0; i < 10; i++) {
            sum += bmp.readPressure();
            delay(75);
        }

        bmpBaseline = sum / 10.0f;

        dbg("[BMP280]  OK at 0x");

        if (Serial) {
            Serial.print(bmpAddr, HEX);
            Serial.print("  baseline=");
            Serial.print(bmpBaseline, 1);
            Serial.println(" Pa");
        }

    } else {

        dbgln("[BMP280]  FAIL -- check wiring");

    }


    pinMode(BATTERY_ADC_PIN, INPUT);

    analogReadResolution(12);
    analogSetAttenuation(ADC_11db);

    connectWifi();

    dbgln("");
    dbgln("[READY] Starting sensor loop...");
    dbgln("------------------------------------------");
}


//  WIFI

void connectWifi() {

    dbgln("[WiFi] Starting WiFiManager...");

    WiFiManager wm;

    wm.setConnectTimeout(30);
    wm.setConfigPortalTimeout(120);

    bool connected = wm.autoConnect("SmartCare-Setup");

    if (connected) {

        dbgln("");

        dbg("[WiFi] Connected! IP: ");

        if (Serial)
            Serial.println(WiFi.localIP());

        dbg("[WiFi] Server: https://");
        dbg(SERVER_HOST);
        dbgln(":443");

    } else {

        dbgln("[WiFi] WiFiManager timed out — rebooting...");

        delay(1000);

        ESP.restart();

    }
}


//  MAIN LOOP

void loop() {

    esp_task_wdt_reset();

    unsigned long now = millis();


    // WiFi reconnect

    if (WiFi.status() != WL_CONNECTED) {

        if (now - lastWifiRetryMs >= WIFI_RETRY_INTERVAL) {

            dbgln("[WiFi] Not connected -- reconnecting...");

            WiFi.reconnect();

            lastWifiRetryMs = now;
        }
    }


    // Sample sensors

    if (now - lastSampleMs >= SAMPLE_INTERVAL_MS) {

        lastSampleMs = now;

        if (readMPU(
            lastAx,
            lastAy,
            lastAz,
            lastGx,
            lastGy,
            lastGz,
            lastTempC
        )) {

            float totalMS2 =
                sqrtf(
                    lastAx * lastAx +
                    lastAy * lastAy +
                    lastAz * lastAz
                );

            lastTotalAccelG = totalMS2 / 9.81f;

            rawAccelMag = fabsf(lastTotalAccelG - 1.0f);

            rawGyroMag =
                sqrtf(
                    lastGx * lastGx +
                    lastGy * lastGy +
                    lastGz * lastGz
                );


            smoothAccelMag =
                ALPHA * rawAccelMag +
                (1.0f - ALPHA) * smoothAccelMag;

            smoothGyroMag =
                ALPHA * rawGyroMag +
                (1.0f - ALPHA) * smoothGyroMag;


            // Throw detection

            if (
                !throwSpikeDetected &&
                (
                    rawAccelMag > THROW_ACCEL_SPIKE ||
                    rawGyroMag > THROW_GYRO_SPIKE
                )
            ) {

                throwSpikeDetected = true;
                throwSpikeMs = now;

                dbgln("[THROW] Launch spike detected!");
            }


            if (throwSpikeDetected && !throwDetected) {

                if (now - throwSpikeMs <= THROW_FREEFALL_MS) {

                    if (lastTotalAccelG < FREEFALL_ACCEL_MAX) {

                        throwDetected = true;
                        throwDetectedMs = now;
                        throwJustConfirmed = true;

                        dbgln("[THROW] Freefall confirmed!");
                    }

                } else {

                    throwSpikeDetected = false;
                }
            }


            if (bmpReady)
                lastPressure = bmp.readPressure();

            lastGrip = readGrip();

            lastBattPct = readBatteryPercent();


            // Behavior

            const char* beh = classifyBehavior();

            bool changed =
                (strcmp(beh, prevBehavior) != 0);


            strncpy(
                lastBehavior,
                beh,
                sizeof(lastBehavior) - 1
            );

            lastBehavior[
                sizeof(lastBehavior) - 1
            ] = '\0';


            if (changed) {

                dbgln("##########################################");

                dbg("  BEHAVIOR CHANGED: ");

                dbg(prevBehavior);

                dbg(" -> ");

                dbgln(beh);

                dbgln("##########################################");


                strncpy(
                    prevBehavior,
                    beh,
                    sizeof(prevBehavior) - 1
                );

                prevBehavior[
                    sizeof(prevBehavior) - 1
                ] = '\0';
            }


            // Live bar graph

            if (Serial) {

                int aBar =
                    (int)constrain(
                        rawAccelMag / 4.0f * 20.0f,
                        0,
                        20
                    );

                int gBar =
                    (int)constrain(
                        rawGyroMag / 250.0f * 20.0f,
                        0,
                        20
                    );


                char aVis[21];
                char gVis[21];


                for (int i = 0; i < 20; i++) {

                    aVis[i] =
                        (i < aBar) ? '#' : '-';

                    gVis[i] =
                        (i < gBar) ? '#' : '-';
                }


                aVis[20] = '\0';
                gVis[20] = '\0';


                const char* label;


                if (strcmp(beh, "throwing") == 0)
                    label = "[ THROW       ]";

                else if (strcmp(beh, "aggressive") == 0)
                    label = "[ AGGRESSIVE  ]";

                else if (strcmp(beh, "agitation") == 0)
                    label = "[ AGITATION   ]";

                else if (strcmp(beh, "self_regulation") == 0)
                    label = "[ SELF-REG    ]";

                else if (strcmp(beh, "focused_play") == 0)
                    label = "[ FOCUSED     ]";

                else
                    label = "[ CALM        ]";


                Serial.print(" ");
                Serial.print(label);

                Serial.print(" A:[");
                Serial.print(aVis);
                Serial.print("] ");

                Serial.print(rawAccelMag, 3);
                Serial.print("g");

                Serial.print("  G:[");
                Serial.print(gVis);
                Serial.print("] ");

                Serial.print(rawGyroMag, 1);
                Serial.print("d/s");

                Serial.print("  sA:");
                Serial.print(smoothAccelMag, 3);

                Serial.print("  sG:");
                Serial.print(smoothGyroMag, 1);

                Serial.print("  grip:");
                Serial.print(lastGrip, 2);

                Serial.print("  batt:");
                Serial.print(lastBattPct);

                Serial.println("%");
            }
        }
    }


    // Immediate push on throw

    if (throwJustConfirmed) {

        throwJustConfirmed = false;

        dbgln("[PUSH] Immediate throw push!");

        pushToServer();

        lastPushMs = now;

        return;
    }


    // Normal push

    if (now - lastPushMs >= pushIntervalMs) {

        lastPushMs = now;

        pushToServer();
    }
}


//  PUSH DATA TO SERVER

void pushToServer() {

    if (WiFi.status() != WL_CONNECTED) {

        dbgln("[PUSH] Skipped -- WiFi not connected");

        pushIntervalMs =
            min(
                (unsigned long)(pushIntervalMs * 2),
                (unsigned long)PUSH_BACKOFF_MAX_MS
            );

        return;
    }


    const char* serverBehavior = lastBehavior;

    if (strcmp(lastBehavior, "throwing") == 0)
        serverBehavior = "aggressive";


    // Signal strength

    const char* signalStrength = "None";

    if (WiFi.status() == WL_CONNECTED) {

        int rssi = WiFi.RSSI();

        if (rssi >= -50)
            signalStrength = "Excellent";

        else if (rssi >= -60)
            signalStrength = "Strong";

        else if (rssi >= -70)
            signalStrength = "Good";

        else if (rssi >= -80)
            signalStrength = "Medium";

        else if (rssi >= -90)
            signalStrength = "Weak";

        else
            signalStrength = "None";
    }


    WiFiClientSecure client;

    // Allows HTTPS connection to Cloudflare/Namecheap
    // without needing to store a certificate on the ESP32.
    client.setInsecure();


    HTTPClient http;

    String url =
        String("https://") +
        SERVER_HOST +
        SERVER_PATH;


    dbg("[PUSH] URL: ");
    dbgln(url.c_str());


    if (!http.begin(client, url)) {

        dbgln("[PUSH] FAIL -- HTTPS begin failed");

        pushFailCount++;

        pushIntervalMs =
            min(
                (unsigned long)(PUSH_INTERVAL_MS * (1 << min(pushFailCount, 6))),
                (unsigned long)PUSH_BACKOFF_MAX_MS
            );

        return;
    }


    http.addHeader(
        "Content-Type",
        "application/x-www-form-urlencoded"
    );

    http.setTimeout(10000);


    String body = "";

    body += "api_key=" + String(API_KEY);

    body +=
        "&device_id=" +
        String(DEVICE_ID);

    body +=
        "&firmware_ver=" +
        String(FIRMWARE_VER);

    body +=
        "&behavior=" +
        String(serverBehavior);

    body +=
        "&accel_x=" +
        String(lastAx, 4);

    body +=
        "&accel_y=" +
        String(lastAy, 4);

    body +=
        "&accel_z=" +
        String(lastAz, 4);

    body +=
        "&gyro_x=" +
        String(lastGx, 4);

    body +=
        "&gyro_y=" +
        String(lastGy, 4);

    body +=
        "&gyro_z=" +
        String(lastGz, 4);

    body +=
        "&temperature=" +
        String(lastTempC, 2);

    body +=
        "&pressure=" +
        String(lastPressure, 2);

    body +=
        "&battery_pct=" +
        String(lastBattPct);

    body +=
        "&signal_strength=" +
        String(signalStrength);


    dbg("[PUSH] behavior=");
    dbg(serverBehavior);

    dbg("  batt=");

    if (Serial) {

        Serial.print(lastBattPct);
        Serial.print("%");
    }

    dbg("  signal=");
    dbg(signalStrength);

    dbg("  -> ");
    dbgln(url.c_str());


    int code = http.POST(body);


    if (code == 200) {

        pushIntervalMs = PUSH_INTERVAL_MS;
        pushFailCount = 0;

        dbg("[PUSH] OK <- ");

        String response = http.getString();

        dbgln(response.c_str());


    } else if (code == 400) {

        dbgln(
            "[PUSH] FAIL HTTP 400 -- bad request"
        );

        dbg("[PUSH] behavior sent: ");
        dbgln(serverBehavior);

        dbgln(
            "[PUSH] check API_KEY matches config/api_keys.php"
        );

        pushFailCount++;


    } else if (code == 401) {

        dbgln(
            "[PUSH] FAIL HTTP 401 -- API_KEY mismatch"
        );

        pushFailCount++;


    } else if (code == 404) {

        dbg(
            "[PUSH] FAIL HTTP 404 -- wrong path/host: "
        );

        dbgln(url.c_str());

        pushFailCount++;


    } else if (code < 0) {

        dbg("[PUSH] FAIL -- HTTPS connection error, code: ");

        if (Serial)
            Serial.println(code);

        pushFailCount++;


    } else {

        dbg("[PUSH] FAIL HTTP ");

        if (Serial)
            Serial.println(code);

        pushFailCount++;
    }


    // Exponential back-off

    if (pushFailCount > 0) {

        pushIntervalMs =
            min(
                (unsigned long)(
                    PUSH_INTERVAL_MS *
                    (1 << min(pushFailCount, 6))
                ),
                (unsigned long)PUSH_BACKOFF_MAX_MS
            );

        dbg("[PUSH] Next push in ");

        if (Serial) {

            Serial.print(
                pushIntervalMs / 1000
            );

            Serial.println("s");
        }
    }


    http.end();
}


//  MPU6050 READ

bool readMPU(
    float &ax,
    float &ay,
    float &az,
    float &gx,
    float &gy,
    float &gz,
    float &tempC
) {

    if (!mpuReady)
        return false;


    sensors_event_t a, g, t;


    if (!mpu.getEvent(&a, &g, &t))
        return false;


    ax = a.acceleration.x;
    ay = a.acceleration.y;
    az = a.acceleration.z;


    gx = g.gyro.x * 57.2958f;
    gy = g.gyro.y * 57.2958f;
    gz = g.gyro.z * 57.2958f;


    tempC = t.temperature;


    return true;
}


//  GRIP SENSOR

float readGrip() {

    if (!bmpReady)
        return 0.0f;


    float delta =
        bmp.readPressure() -
        bmpBaseline;


    float raw =
        (delta > 0.0f) ? delta : 0.0f;


    smoothGrip =
        ALPHA * raw +
        (1.0f - ALPHA) * smoothGrip;


    return smoothGrip;
}


//  BATTERY PERCENT

int readBatteryPercent() {

    long raw = 0;


    for (int i = 0; i < 8; i++) {

        raw += analogRead(
            BATTERY_ADC_PIN
        );

        delay(2);
    }


    raw /= 8;


    float vAdc =
        raw * (3.3f / 4095.0f);


    float ratio =
        (float)BATTERY_DIVIDER_R2 /
        (float)(
            BATTERY_DIVIDER_R1 +
            BATTERY_DIVIDER_R2
        );


    float vBat =
        vAdc / ratio;


    float pct =
        (
            vBat -
            BATTERY_MIN_VOLTS
        )
        /
        (
            BATTERY_MAX_VOLTS -
            BATTERY_MIN_VOLTS
        )
        * 100.0f;


    return (int)constrain(
        pct,
        0.0f,
        100.0f
    );
}


//  BEHAVIOR CLASSIFICATION

const char* classifyBehavior() {

    unsigned long now = millis();


    if (throwDetected) {

        if (
            now - throwDetectedMs <=
            THROW_LATCH_MS
        ) {

            return "throwing";
        }


        throwDetected = false;

        throwSpikeDetected = false;

        dbgln(
            "[THROW] Latch expired -- resuming normal classification"
        );
    }


    bool gripAlert =
        bmpReady &&
        (
            lastGrip >=
            AGGR_PRESSURE_MIN
        );


    // aggressive

    if (
        smoothAccelMag > AGIT_ACCEL_MAX ||
        smoothGyroMag > AGIT_GYRO_MAX ||
        gripAlert
    ) {

        return "aggressive";
    }


    // agitation

    if (
        smoothAccelMag > SELFR_ACCEL_MAX ||
        smoothGyroMag > SELFR_GYRO_MAX
    ) {

        return "agitation";
    }


    // self_regulation

    if (
        smoothAccelMag > FOCUSED_ACCEL_MAX ||
        smoothGyroMag > FOCUSED_GYRO_MAX
    ) {

        return "self_regulation";
    }


    // focused_play

    if (
        smoothAccelMag > CALM_ACCEL_MAX ||
        smoothGyroMag > CALM_GYRO_MAX
    ) {

        return "focused_play";
    }


    // calm

    return "calm";
}