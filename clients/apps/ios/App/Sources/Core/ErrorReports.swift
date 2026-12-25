import Foundation
import MetricKit
import os

/// What breaks in the app goes to the team (Admin → Errors): crashes, which
/// iOS hands over at the next start, and answers of the server the app could
/// not read. Never what a member typed or was sent.
final class ErrorReports: NSObject, MXMetricManagerSubscriber, Sendable {
    static let shared = ErrorReports()

    /// Each kind once, and a few for each start of the app at most.
    private let sent = OSAllocatedUnfairLock<Set<String>>(initialState: [])

    func start() {
        guard AppConfig.apiBaseURL != nil else { return }
        MXMetricManager.shared.add(self)
    }

    func didReceive(_ payloads: [MXDiagnosticPayload]) {
        for payload in payloads {
            for crash in payload.crashDiagnostics ?? [] {
                send(Self.title(of: crash), stack: Self.frames(crash.callStackTree.jsonRepresentation()), version: crash.applicationVersion)
            }
        }
    }

    /// An answer that does not look as the app expects: which one and where in it, without its values.
    func unreadable(_ path: String?, _ error: any Error) {
        let place: String
        switch error {
        case DecodingError.keyNotFound(let key, let context):
            place = "missing “\(key.stringValue)” in \(Self.name(context.codingPath))"
        case DecodingError.typeMismatch(let type, let context):
            place = "not a \(type) at \(Self.name(context.codingPath))"
        case DecodingError.valueNotFound(let type, let context):
            place = "no \(type) at \(Self.name(context.codingPath))"
        case DecodingError.dataCorrupted(let context):
            place = "unreadable at \(Self.name(context.codingPath))"
        default:
            place = "\(type(of: error))"
        }
        send("Unreadable answer: \(place)", page: path)
    }

    private func send(_ message: String, stack: String? = nil, page: String? = nil, version: String = AppConfig.version) {
        guard let base = AppConfig.apiBaseURL else { return }
        let isNew = sent.withLock { sent in sent.count < 10 && sent.insert(message + (page ?? "")).inserted }
        guard isNew else { return }
        var request = URLRequest(url: base.appending(path: "api/v1/errors"), timeoutInterval: 20)
        request.httpMethod = "POST"
        request.setValue("application/json", forHTTPHeaderField: "Content-Type")
        request.setValue("application/json", forHTTPHeaderField: "Accept")
        request.httpBody = try? APIClient.encoder.encode(Report(
            source: "iphone", message: String(message.prefix(1000)), stack: stack.map { String($0.prefix(8000)) }, page: page, version: version, device: Self.device
        ))
        let ready = request
        Task(priority: .background) { _ = try? await URLSession.shared.data(for: ready) }
    }

    private struct Report: Encodable {
        let source: String
        let message: String
        let stack: String?
        let page: String?
        let version: String
        let device: String
    }

    private static func name(_ path: [any CodingKey]) -> String {
        path.isEmpty ? "the answer" : path.map { $0.intValue == nil ? $0.stringValue : "[]" }.joined(separator: ".")
    }

    /// "Crash: EXC_BREAKPOINT (SIGTRAP)" and iOS's own reason when it gives one.
    private static func title(of crash: MXCrashDiagnostic) -> String {
        let exceptions = [1: "EXC_BAD_ACCESS", 2: "EXC_BAD_INSTRUCTION", 3: "EXC_ARITHMETIC", 5: "EXC_SOFTWARE", 6: "EXC_BREAKPOINT", 10: "EXC_CRASH", 11: "EXC_RESOURCE", 12: "EXC_GUARD"]
        let signals = [4: "SIGILL", 5: "SIGTRAP", 6: "SIGABRT", 8: "SIGFPE", 9: "SIGKILL", 10: "SIGBUS", 11: "SIGSEGV"]
        let exception = crash.exceptionType.map { exceptions[$0.intValue] ?? "exception \($0)" } ?? "unknown"
        let signal = crash.signal.map { signals[$0.intValue] ?? "signal \($0)" } ?? "no signal"
        let reason = crash.exceptionReason?.composedMessage ?? crash.terminationReason ?? ""
        return "Crash: \(exception) (\(signal)) \(reason.prefix(300))".trimmingCharacters(in: .whitespaces)
    }

    /// The thread that crashed, one line for each step: the binary and how far into it.
    /// With the build's symbols (the artifact "symbols"): atos -o App.app.dSYM/… -offset <number>.
    private static func frames(_ json: Data) -> String {
        guard let tree = try? JSONSerialization.jsonObject(with: json) as? [String: Any],
              let stacks = tree["callStacks"] as? [[String: Any]],
              let stack = stacks.first(where: { $0["threadAttributed"] as? Bool == true }) ?? stacks.first else { return "" }
        var lines: [String] = []
        var frame = (stack["callStackRootFrames"] as? [[String: Any]])?.first
        while let current = frame, lines.count < 40 {
            let binary = current["binaryName"] as? String ?? "?"
            let offset = current["offsetIntoBinaryTextSegment"] as? Int ?? 0
            lines.append("\(binary) +\(offset)")
            frame = (current["subFrames"] as? [[String: Any]])?.first
        }
        return lines.joined(separator: "\n")
    }

    /// "iPhone17,1, iOS 26.2".
    private static let device: String = {
        var system = utsname()
        uname(&system)
        let model = withUnsafeBytes(of: &system.machine) { bytes in
            String(decoding: bytes.prefix { $0 != 0 }, as: UTF8.self)
        }
        let version = ProcessInfo.processInfo.operatingSystemVersion
        return "\(model), iOS \(version.majorVersion).\(version.minorVersion)"
    }()
}
