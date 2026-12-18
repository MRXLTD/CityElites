import Foundation
import Security

/// The API token in the Keychain: this device only, readable after the first
/// unlock (so a background refresh can use it later), gone when the app is deleted.
/// When the Keychain refuses (an unsigned simulator build has no access), the
/// token is kept in memory for this launch instead of signing out at once.
struct TokenStore: Sendable {
    var service: String = Bundle.main.bundleIdentifier ?? "app"
    var account: String = "api-token"

    private static let memory = MemoryToken()

    func read() -> String? {
        if let token = Self.memory.value { return token }
        var query = baseQuery
        query[kSecReturnData as String] = true
        query[kSecMatchLimit as String] = kSecMatchLimitOne
        var item: CFTypeRef?
        guard SecItemCopyMatching(query as CFDictionary, &item) == errSecSuccess,
              let data = item as? Data else { return nil }
        return String(data: data, encoding: .utf8)
    }

    func save(_ token: String) {
        clear()
        var query = baseQuery
        query[kSecValueData as String] = Data(token.utf8)
        query[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
        if SecItemAdd(query as CFDictionary, nil) != errSecSuccess {
            Self.memory.value = token
        }
    }

    func clear() {
        Self.memory.value = nil
        SecItemDelete(baseQuery as CFDictionary)
    }

    private var baseQuery: [String: Any] {
        [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: account,
        ]
    }
}

/// The token for this launch only, when the Keychain is unavailable.
private final class MemoryToken: @unchecked Sendable {
    private let lock = NSLock()
    private var stored: String?

    var value: String? {
        get { lock.withLock { stored } }
        set { lock.withLock { stored = newValue } }
    }
}
