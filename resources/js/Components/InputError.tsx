interface InputErrorProps {
    message?: string;
}

export default function InputError({ message }: InputErrorProps) {
    if (!message) {
        return null;
    }

    return <p className="mt-1 text-sm text-red-600">{message}</p>;
}
